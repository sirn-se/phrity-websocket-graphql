<?php

namespace Phrity\WebSocket\GraphQL;

use Closure;
use GraphQL\Error\{
    Error,
    FormattedError,
    InvariantViolation,
};
use GraphQL\Executor\{
    Executor,
    ExecutionResult,
};
use GraphQL\Executor\Promise\{
    Promise,
    PromiseAdapter,
};
use GraphQL\Executor\Promise\Adapter\SyncPromiseAdapter;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\Parser;
use GraphQL\Server\{
    OperationParams,
    RequestError,
    ServerConfig,
};
use GraphQL\Server\Exception\{
    BatchedQueriesAreNotSupported,
    FailedToDetermineOperationType,
};
use GraphQL\Utils\AST;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\{
    QueryComplexity,
    ValidationRule,
};
use Throwable;
use WebSocket\Connection;

class Operation
{
    private bool $isBatch = false;
    private bool $isExecutable = false;
    /** @var list<array> $operations */
    private array $operations = [];
    private Promise|null $requestError = null;


    /* ---------- Public methods ----------------------------------------------------------------------------------- */

    /**
     * @codeCoverageIgnore
     */
    public function __construct(
        private OperationHelper $helper,
        private ServerConfig $serverConfig,
        private PromiseAdapter $promiseAdapter,
        private Connection $connection,
    ) {
    }

    /**
     * @param array<string, string>|list<array<string, string>> $request
     * @codeCoverageIgnore
     */
    public function prepare(array $request): bool
    {
        // Create operation(s)
        if (array_is_list($request)) {
            $this->isBatch = true;
            foreach ($request as $opRequest) {
                /** @var array<string, string> $opRequest */
                $this->createOperations($opRequest);
            }
        } else {
            /** @var array<string, string> $request */
            $this->createOperations($request);
        }

        // Resolve and abort on request error
        if ($this->requestError !== null) {
            $this->resolve($this->requestError);
        }
        $this->isExecutable = !empty($this->operations);
        return $this->isExecutable;
    }

    /**
     * @codeCoverageIgnore
     */
    public function execute(bool $keepOpen = false): bool
    {
        if (!$this->isExecutable()) {
            return false;
        }
        $promises = array_map(function (array $operation): Promise {
            return $this->createPromise(...$operation);
        }, $this->operations);
        $promise = $this->isBatch ? $this->promiseAdapter->all($promises) : $promises[0];
        if ($promise !== null) {
            $this->resolve($promise);
        }
        $result = $this->isExecutable;
        $this->isExecutable = $this->isExecutable && $keepOpen;
        return $result;
    }

    /**
     * @codeCoverageIgnore
     */
    public function hasRequestError(): bool
    {
        return $this->requestError !== null;
    }

    /**
     * @codeCoverageIgnore
     */
    public function isExecutable(): bool
    {
        return $this->isExecutable;
    }


    /* ---------- Private helper methods --------------------------------------------------------------------------- */

    /**
     * @param array<string, string> $opRequest
     * @codeCoverageIgnore
     */
    private function createOperations(array $opRequest): void
    {
        $errorResult = null;

        try {
            /** @throws RequestError */
            $this->validateBatch();
            $operationParams = OperationParams::create($opRequest);

            $this->validateOperationParams($operationParams);
            $document = $this->getDocument($operationParams);
            $operationType = $this->getOperationType($operationParams, $document);
            $this->validateRules($operationParams, $document, $operationType);

            $this->operations[] = [$operationParams, $document, $operationType];
        } catch (OperationException $e) {
            $errorResult = new ExecutionResult(null, $e->getErrors());
        } catch (RequestError $e) {
            $errorResult = new ExecutionResult(null, [Error::createLocatedError($e)]);
        } catch (Throwable $e) {
            $errorResult = new ExecutionResult(null, [Error::createLocatedError($e)]);
        }

        if ($errorResult !== null) {
            $this->requestError = $this->promiseAdapter->createFulfilled($errorResult);
            $this->requestError->then($this->getErrorHandler());
        }
    }

    /**
     * @codeCoverageIgnore
     */
    private function getDocument(OperationParams $operationParams): DocumentNode
    {
        $document = $operationParams->queryId !== null
            ? $this->helper->getPersistedQuery($operationParams)
            : $operationParams->query;
        return $document instanceof DocumentNode ? $document : Parser::parse($document);
    }

    /**
     * @codeCoverageIgnore
     */
    private function validateBatch(): void
    {
        if ($this->isBatch && !$this->serverConfig->getQueryBatching()) {
            throw new BatchedQueriesAreNotSupported('Batched queries are not supported by this server');
        }
    }

    /**
     * @throws OperationException
     * @xcodeCoverageIgnore
     */
    private function validateOperationParams(OperationParams $operationParams): void
    {
        $errors = $this->helper->validateOperationParams($operationParams);
        if ($errors !== []) {
            $locatedErrors = array_map(
                [Error::class, 'createLocatedError'],
                $errors
            );
            throw new OperationException('Failed validating operation params', $locatedErrors);
        }
    }

    /**
     * @throws OperationException
     * @xcodeCoverageIgnore
     */
    private function validateRules(
        OperationParams $operationParams,
        DocumentNode $document,
        string $operationType
    ): void {
        $validationRules = $this->helper->getValidationRules($operationParams, $document, $operationType);
        $variableValues = $operationParams->variables;
        $schema = $this->helper->getSchema();

        if ($validationRules === null) {
            $queryComplexity = DocumentValidator::getRule(QueryComplexity::class);
            assert(
                $queryComplexity instanceof QueryComplexity,
                'should not register a different rule for QueryComplexity'
            );
            $queryComplexity->setRawVariableValues($variableValues);
        } else {
            foreach ($validationRules as $rule) {
                if ($rule instanceof QueryComplexity) {
                    $rule->setRawVariableValues($variableValues);
                }
            }
        }

        $validationErrors = DocumentValidator::validate($schema, $document, $validationRules);
        if ($validationErrors !== []) {
            throw new OperationException('Failed validating rules', $validationErrors);
        }
    }

    /**
     * @xcodeCoverageIgnore
     */
    private function getOperationType(OperationParams $operationParams, DocumentNode $document): string
    {
        $operationAST = AST::getOperationAST($document, $operationParams->operation);
        if ($operationAST === null) {
            throw new FailedToDetermineOperationType('Failed to determine operation type');
        }
        return $operationAST->operation;
    }

    /**
     * @xcodeCoverageIgnore
     */
    private function createPromise(
        OperationParams $operationParams,
        DocumentNode $document,
        string $operationType,
    ): Promise {
        try {
            /** @throws Error */
            $promise =  Executor::promiseToExecute(
                $this->promiseAdapter,
                $this->helper->getSchema(),
                $document,
                $this->helper->getRootValue($operationParams, $document, $operationType),
                $this->helper->getContextValue($operationParams, $document, $operationType),
                $operationParams->variables,
                $operationParams->operation,
                $this->serverConfig->getFieldResolver(),
            );
        } catch (Error $e) {
            $promise = $this->promiseAdapter->createFulfilled(
                new ExecutionResult(null, [$e])
            );
            $this->isExecutable = false;
        }
        return $promise->then($this->getErrorHandler());
    }

    /**
     * @xcodeCoverageIgnore
     */
    private function getErrorHandler(): Closure
    {
        return function (ExecutionResult $result): ExecutionResult {
            $result->setErrorsHandler($this->serverConfig->getErrorsHandler());
            $result->setErrorFormatter(
                FormattedError::prepareFormatter(
                    $this->serverConfig->getErrorFormatter(),
                    $this->serverConfig->getDebugFlag()
                )
            );
            return $result;
        };
    }

    /**
     * @xcodeCoverageIgnore
     */
    private function resolve(Promise $promise): void
    {
        if ($this->promiseAdapter instanceof SyncPromiseAdapter) {
            $this->emit($this->promiseAdapter->wait($promise));
        } else {
            $promise->then(function (ExecutionResult|array $actualResult): void {
                $this->emit($actualResult);
            });
        }
    }

    /**
     * @param ExecutionResult|array<ExecutionResult> $result
     * @xcodeCoverageIgnore
     */
    private function emit(ExecutionResult|array $result): void
    {
        $encoded = json_encode($result, flags: JSON_THROW_ON_ERROR);
        $this->connection->text($encoded);
    }
}
