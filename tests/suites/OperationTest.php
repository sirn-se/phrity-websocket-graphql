<?php

declare(strict_types=1);

namespace Phrity\WebSocket\GraphQL\Test;

use Closure;
use GraphQL\Error\Error;
use GraphQL\Executor\Promise\Adapter\AmpPromiseAdapter;
use GraphQL\Server\{
    OperationParams,
    ServerConfig,
};
use GraphQL\Type\{
    Schema,
    SchemaConfig,
};
use GraphQL\Type\Definition\{
    ObjectType,
    Type,
};
use GraphQL\Validator\DocumentValidator;
use PHPUnit\Framework\TestCase;
use Phrity\WebSocket\GraphQL\{
    Operation,
    OperationHelper,
};
use Phrity\Net\Mock\{
    Mock,
    SocketStream,
};
use WebSocket\Connection;

class OperationTest extends TestCase
{
    public function setUp(): void
    {
        error_reporting(-1);
    }


    /* ---------- Success flows ------------------------------------------------------------------------------------ */

    public function testNormalOperation(): void
    {
        $params = ['query' => '{ hello }'];
        $expected = '{"data":{"hello":"world"}}';
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default) use ($expected) {
            switch ($counter) {
                case 8:
                    $this->assertEquals($expected, mb_substr($params[0], 2)); // Strip header
                    break;
            }
            return $default($params);
        });

        $config = $this->getGqlConfig();
        $helper = new OperationHelper($config);
        $connection = $this->getConnection();

        $operation = $helper->createOperation($connection);
        $this->assertInstanceOf(Operation::class, $operation);
        $this->assertEquals([], $operation->getRootFields());

        $prepared = $operation->prepare($params);
        $this->assertTrue($prepared);
        $this->assertTrue($operation->isExecutable());
        $this->assertFalse($operation->hasRequestError());
        $this->assertEquals('query', $operation->getType());
        $this->assertEquals(['hello'], $operation->getRootFields());

        $executed = $operation->execute();
        $this->assertTrue($executed);
        $this->assertFalse($operation->isExecutable());
        $this->assertFalse($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertFalse($executed);
    }

    public function testExpire(): void
    {
        $params = ['query' => '{ hello }'];
        $expected = '{"data":{"hello":"world"}}';
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default) use ($expected) {
            switch ($counter) {
                case 8:
                    $this->assertEquals($expected, mb_substr($params[0], 2)); // Strip header
                    break;
            }
            return $default($params);
        });

        $config = $this->getGqlConfig();
        $helper = new OperationHelper($config);
        $connection = $this->getConnection();

        $operation = $helper->createOperation($connection);
        $this->assertInstanceOf(Operation::class, $operation);

        $prepared = $operation->prepare($params);
        $this->assertTrue($prepared);
        $this->assertTrue($operation->isExecutable());
        $this->assertFalse($operation->hasRequestError());
        $this->assertEquals('query', $operation->getType());
        $this->assertEquals(['hello'], $operation->getRootFields());

        $operation->expire();
        $this->assertFalse($operation->isExecutable());
        $this->assertFalse($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertFalse($executed);
    }

    public function testClosedConnection(): void
    {
        $params = ['query' => '{ hello }'];
        $expected = '{"data":{"hello":"world"}}';
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default) {
            return $default($params);
        });

        $config = $this->getGqlConfig();
        $helper = new OperationHelper($config);
        $connection = $this->getConnection();

        $operation = $helper->createOperation($connection);
        $this->assertInstanceOf(Operation::class, $operation);
        $this->assertEquals([], $operation->getRootFields());

        $prepared = $operation->prepare($params);
        $this->assertTrue($prepared);
        $this->assertTrue($operation->isExecutable());
        $this->assertFalse($operation->hasRequestError());
        $this->assertEquals('query', $operation->getType());
        $this->assertEquals(['hello'], $operation->getRootFields());

        $connection->closeWrite();
        $this->assertFalse($operation->isExecutable());
        $this->assertFalse($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertFalse($executed);
    }

    public function testNonExpiringOperation(): void
    {
        $params = ['query' => '{ hello }'];
        $expected = '{"data":{"hello":"world"}}';
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default) use ($expected) {
            switch ($counter) {
                case 8:
                    $this->assertEquals($expected, mb_substr($params[0], 2)); // Strip header
                    break;
            }
            return $default($params);
        });

        $config = $this->getGqlConfig();
        $helper = new OperationHelper($config);
        $connection = $this->getConnection();

        $operation = $helper->createOperation($connection);
        $this->assertInstanceOf(Operation::class, $operation);

        $prepared = $operation->prepare($params);
        $this->assertTrue($prepared);
        $this->assertTrue($operation->isExecutable());
        $this->assertFalse($operation->hasRequestError());
        $this->assertEquals('query', $operation->getType());
        $this->assertEquals(['hello'], $operation->getRootFields());

        $executed = $operation->execute(true);
        $this->assertTrue($executed);
        $this->assertTrue($operation->isExecutable());
        $this->assertFalse($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertTrue($executed);
    }

    public function testBatchOperation(): void
    {
        $params = [['query' => '{ hello }'], ['query' => '{ hello }']];
        $expected = '[{"data":{"hello":"world"}},{"data":{"hello":"world"}}]';
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default) use ($expected) {
            switch ($counter) {
                case 8:
                    $this->assertEquals($expected, mb_substr($params[0], 2)); // Strip header
                    break;
            }
            return $default($params);
        });

        $config = $this->getGqlConfig();
        $config->setQueryBatching(true);
        $helper = new OperationHelper($config);
        $connection = $this->getConnection();

        $operation = $helper->createOperation($connection);
        $this->assertInstanceOf(Operation::class, $operation);

        $prepared = $operation->prepare($params);
        $this->assertTrue($prepared);
        $this->assertTrue($operation->isExecutable());
        $this->assertFalse($operation->hasRequestError());
        $this->assertEquals(['query', 'query'], $operation->getType());
        $this->assertEquals(['hello', 'hello'], $operation->getRootFields());

        $executed = $operation->execute();
        $this->assertTrue($executed);
        $this->assertFalse($operation->isExecutable());
        $this->assertFalse($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertFalse($executed);
    }

    public function testValidators(): void
    {
        $params = ['query' => '{ hello }'];
        $expected = '{"data":{"hello":"world"}}';
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default) use ($expected) {
            switch ($counter) {
                case 8:
                    $this->assertEquals($expected, mb_substr($params[0], 2)); // Strip header
                    break;
            }
            return $default($params);
        });

        $config = $this->getGqlConfig();
        $config->setValidationRules(DocumentValidator::allRules());
        $helper = new OperationHelper($config);
        $connection = $this->getConnection();

        $operation = $helper->createOperation($connection);
        $this->assertInstanceOf(Operation::class, $operation);

        $prepared = $operation->prepare($params);
        $this->assertTrue($prepared);
        $this->assertTrue($operation->isExecutable());
        $this->assertFalse($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertTrue($executed);
        $this->assertFalse($operation->isExecutable());
        $this->assertFalse($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertFalse($executed);
    }

    public function testAmpPromiseAdatpterOperation(): void
    {
        $params = ['query' => '{ hello }'];
        $expected = '{"data":{"hello":"world"}}';
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default) use ($expected) {
            switch ($counter) {
                case 8:
                    $this->assertEquals($expected, mb_substr($params[0], 2)); // Strip header
                    break;
            }
            return $default($params);
        });

        $config = $this->getGqlConfig();
        $config->setPromiseAdapter(new AmpPromiseAdapter());
        $helper = new OperationHelper($config);
        $connection = $this->getConnection();

        $operation = $helper->createOperation($connection);
        $this->assertInstanceOf(Operation::class, $operation);

        $prepared = $operation->prepare($params);
        $this->assertTrue($prepared);
        $this->assertTrue($operation->isExecutable());
        $this->assertFalse($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertTrue($executed);
        $this->assertFalse($operation->isExecutable());
        $this->assertFalse($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertFalse($executed);
    }


    /* ---------- Query errors ------------------------------------------------------------------------------------- */

    public function testPersistedQueryNotSupportedError(): void
    {
        $params = ['queryId' => 'persisted'];
        $expected = '{"errors":[{"message":"Persisted queries are not supported by this server"}]}';
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default) use ($expected) {
            switch ($counter) {
                case 8:
                    $this->assertEquals($expected, mb_substr($params[0], 2)); // Strip header
                    break;
            }
            return $default($params);
        });

        $config = $this->getGqlConfig();
        $config->setQueryBatching(false);
        $helper = new OperationHelper($config);
        $connection = $this->getConnection();

        $operation = $helper->createOperation($connection);
        $this->assertInstanceOf(Operation::class, $operation);

        $prepared = $operation->prepare($params);
        $this->assertFalse($prepared);
        $this->assertFalse($operation->isExecutable());
        $this->assertTrue($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertFalse($executed);
    }

    public function testBatchNotSupportedError(): void
    {
        $params = [['query' => '{ hello }'], ['query' => '{ hello }']];
        $expected = '{"errors":[{"message":"Batched queries are not supported by this server"}]}';
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default) use ($expected) {
            switch ($counter) {
                case 8:
                    $this->assertEquals($expected, mb_substr($params[0], 2)); // Strip header
                    break;
            }
            return $default($params);
        });

        $config = $this->getGqlConfig();
        $helper = new OperationHelper($config);
        $connection = $this->getConnection();

        $operation = $helper->createOperation($connection);
        $this->assertInstanceOf(Operation::class, $operation);

        $prepared = $operation->prepare($params);
        $this->assertFalse($prepared);
        $this->assertFalse($operation->isExecutable());
        $this->assertTrue($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertFalse($executed);
    }

    public function testInvalidParamsError(): void
    {
        $params = ['invalid' => '{ hello }'];
        $expected = '{"errors":[{"message":"GraphQL Request must include at least one '
            . 'of those two parameters: \"query\" or \"queryId\""}]}';
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default) use ($expected) {
            switch ($counter) {
                case 8:
                    $this->assertEquals($expected, mb_substr($params[0], 2)); // Strip header
                    break;
            }
            return $default($params);
        });

        $config = $this->getGqlConfig();
        $config->setQueryBatching(false);
        $helper = new OperationHelper($config);
        $connection = $this->getConnection();

        $operation = $helper->createOperation($connection);
        $this->assertInstanceOf(Operation::class, $operation);

        $prepared = $operation->prepare($params);
        $this->assertFalse($prepared);
        $this->assertFalse($operation->isExecutable());
        $this->assertTrue($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertFalse($executed);
    }

    public function testFailedOperationTypeError(): void
    {
        $params = ['query' => '{ hello }', 'operationname' => 'test'];
        $expected = '{"errors":[{"message":"Failed to determine operation type"}]}';
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default) use ($expected) {
            switch ($counter) {
                case 8:
                    $this->assertEquals($expected, mb_substr($params[0], 2)); // Strip header
                    break;
            }
            return $default($params);
        });

        $config = $this->getGqlConfig();
        $helper = new OperationHelper($config);
        $connection = $this->getConnection();

        $operation = $helper->createOperation($connection);
        $this->assertInstanceOf(Operation::class, $operation);

        $prepared = $operation->prepare($params);
        $this->assertFalse($prepared);
        $this->assertFalse($operation->isExecutable());
        $this->assertTrue($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertFalse($executed);
    }

    public function testInternalServerError(): void
    {
        $params = ['queryId' => 'persisted'];
        $expected = '{"errors":[{"message":"Internal server error"}]}';
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default) use ($expected) {
            switch ($counter) {
                case 8:
                    $this->assertEquals($expected, mb_substr($params[0], 2)); // Strip header
                    break;
            }
            return $default($params);
        });

        $config = $this->getGqlConfig();
        // @phpstan-ignore argument.type
        $config->setPersistedQueryLoader(function (string $queryId, OperationParams $operationParams) {
            return false;
        });
        $helper = new OperationHelper($config);
        $connection = $this->getConnection();

        $operation = $helper->createOperation($connection);
        $this->assertInstanceOf(Operation::class, $operation);

        $prepared = $operation->prepare($params);
        $this->assertFalse($prepared);
        $this->assertFalse($operation->isExecutable());
        $this->assertTrue($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertFalse($executed);
    }

    public function testValidationError(): void
    {
        $params = ['query' => '{ invalid }'];
        $expected = '{"errors":[{"message":"Cannot query field \"invalid\" '
            . 'on type \"Query\".","locations":[{"line":1,"column":3}]}]}';
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default) use ($expected) {
            switch ($counter) {
                case 8:
                    $this->assertEquals($expected, mb_substr($params[0], 2)); // Strip header
                    break;
            }
            return $default($params);
        });

        $config = $this->getGqlConfig();
        $helper = new OperationHelper($config);
        $connection = $this->getConnection();

        $operation = $helper->createOperation($connection);
        $this->assertInstanceOf(Operation::class, $operation);

        $prepared = $operation->prepare($params);
        $this->assertFalse($prepared);
        $this->assertFalse($operation->isExecutable());
        $this->assertTrue($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertFalse($executed);
    }


    /* ---------- Execution errors --------------------------------------------------------------------------------- */

    public function testExecutionError(): void
    {
        $params = ['query' => '{ hello }'];
        $expected = '{"errors":[{"message":"Execution mock error"}]}';
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default) use ($expected) {
            switch ($counter) {
                case 8:
                    $this->assertEquals($expected, mb_substr($params[0], 2)); // Strip header
                    break;
            }
            return $default($params);
        });

        $config = $this->getGqlConfig();
        $config->setContext(function () {
            throw new Error('Execution mock error');
        });
        $helper = new OperationHelper($config);
        $connection = $this->getConnection();

        $operation = $helper->createOperation($connection);
        $this->assertInstanceOf(Operation::class, $operation);

        $prepared = $operation->prepare($params);
        $this->assertTrue($prepared);
        $this->assertTrue($operation->isExecutable());
        $this->assertFalse($operation->hasRequestError());

        $executed = $operation->execute();
        $this->assertFalse($executed);
    }


    /* ---------- Private helpers ---------------------------------------------------------------------------------- */

    private function getConnection(): Connection
    {
        $temp = tmpfile();
        $stream = new SocketStream($temp);
        return new Connection($stream, false, false);
    }

    private function getGqlConfig(): ServerConfig
    {
        $query = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'hello' => [
                    'type' => Type::string(),
                    'args' => [],
                    'resolve' => function ($objectValue, $args, $uow) {
                        return 'world';
                    },
                ],
            ],
        ]);
        $config = SchemaConfig::create()->setQuery($query);
        return ServerConfig::create([
            'schema' => new Schema($config),
        ]);
    }
}
