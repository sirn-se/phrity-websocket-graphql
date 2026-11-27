<?php

namespace Phrity\WebSocket\GraphQL;

use GraphQL\Error\InvariantViolation;
use GraphQL\Executor\Executor;
use GraphQL\Executor\Promise\PromiseAdapter;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Server\{
    Helper,
    OperationParams,
    ServerConfig,
};
use GraphQL\Type\Schema;
use WebSocket\Connection;

class OperationHelper extends Helper
{
    private ServerConfig $serverConfig;
    private PromiseAdapter $promiseAdapter;

    public function __construct(ServerConfig $serverConfig)
    {
        $this->serverConfig = $serverConfig;
        $this->getSchema(); // Exception if schema not set
        $this->promiseAdapter = $this->serverConfig->getPromiseAdapter() ?? Executor::getDefaultPromiseAdapter();
    }

    /* ---------- Public methods ----------------------------------------------------------------------------------- */

    public function createOperation(Connection $connection): Operation
    {
        return new Operation($this, $this->serverConfig, $this->promiseAdapter, $connection);
    }


    /* ---------- Wrappers for protected methods in Helper --------------------------------------------------------- */

    public function getRootValue(
        OperationParams $operationParams,
        DocumentNode $document,
        string $operationType
    ): mixed {
        return $this->resolveRootValue($this->serverConfig, $operationParams, $document, $operationType);
    }

    public function getContextValue(
        OperationParams $operationParams,
        DocumentNode $document,
        string $operationType
    ): mixed {
        return $this->resolveContextValue($this->serverConfig, $operationParams, $document, $operationType);
    }

    /**
     * @return array<mixed>|null
     */
    public function getValidationRules(
        OperationParams $operationParams,
        DocumentNode $document,
        string $operationType
    ): array|null {
        return $this->resolveValidationRules($this->serverConfig, $operationParams, $document, $operationType);
    }

    public function getPersistedQuery(OperationParams $operationParams): DocumentNode|string
    {
        return $this->loadPersistedQuery($this->serverConfig, $operationParams);
    }

    public function getSchema(): Schema
    {
        $schema = $this->serverConfig->getSchema();
        if ($schema === null) {
            throw new InvariantViolation('Schema is required for the server');
        }
        return $schema;
    }
}
