<?php

declare(strict_types=1);

namespace Phrity\WebSocket\GraphQL\Test;

use Closure;
use Exception;
use GraphQL\Error\InvariantViolation;
use GraphQL\Server\ServerConfig;
use GraphQL\Type\{
    Schema,
    SchemaConfig,
};
use GraphQL\Type\Definition\{
    ObjectType,
    Type,
};
use PHPUnit\Framework\TestCase;
use Phrity\WebSocket\GraphQL\{
    Middleware,
    Operation,
};
use Phrity\Net\Mock\{
    Mock,
    SocketStream,
    StreamCollection,
    StreamFactory,
};
use WebSocket\{
    Client,
    Server,
};
use WebSocket\Exception\{
    CloseException,
    ConnectionFailureException,
};
use WebSocket\Middleware\CloseHandler;

class MiddlewareTest extends TestCase
{
    private SocketStream|null $connection = null;

    public function setUp(): void
    {
        error_reporting(-1);
    }

    public function testContentTypeJson(): void
    {
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default, object $instance) {
            switch ($counter) {
                case 8:
                    return $instance;
                case 17:
                    return "GET / HTTP/1.1\r\n";
                case 18:
                    return "Host: 127.0.0.1\r\n";
                case 19:
                    return "User-Agent: websocket-client-php\r\n";
                case 20:
                    return "Connection: Upgrade\r\n";
                case 21:
                    return "Upgrade: websocket\r\n";
                case 22:
                    return "Sec-WebSocket-Key: cktLWXhUdDQ2OXF0ZCFqOQ==\r\n";
                case 23:
                    return "Sec-WebSocket-Version: 13\r\n";
                case 24:
                    return "Content-Type: application/json\r\n";
                case 25:
                    return "\r\n";
                case 27:
                    return base64_decode('gZU=');
                case 28:
                    return base64_decode('89kk+g==');
                case 29:
                    return base64_decode('iPtVj5arXdjJ+1/am7xIlpz5WdiO');
                case 31:
                    // Write server response: {"data":{"hello":"world"}}
                    $this->assertEquals('gRp7ImRhdGEiOnsiaGVsbG8iOiJ3b3JsZCJ9fQ==', base64_encode($params[0]));
                    return $default($params);
                default:
                    return $default($params);
            }
        });

        $gqlConfig = $this->getGqlConfig();

        $server = new Server(8081, streamFactory: new StreamFactory());
        $server->addMiddleware(new Middleware($gqlConfig));
        $server->onText(function ($server, $connection, $message) {
            $this->assertEquals('{"query":"{ hello }"}', $message->getContent());
            $server->stop();
        });
        $server->start();
        $server->disconnect();
    }

    public function testContentTypeGraphQL(): void
    {
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default, object $instance) {
            switch ($counter) {
                case 8:
                    return $instance;
                case 17:
                    return "GET / HTTP/1.1\r\n";
                case 18:
                    return "Host: 127.0.0.1\r\n";
                case 19:
                    return "User-Agent: websocket-client-php\r\n";
                case 20:
                    return "Connection: Upgrade\r\n";
                case 21:
                    return "Upgrade: websocket\r\n";
                case 22:
                    return "Sec-WebSocket-Key: cktLWXhUdDQ2OXF0ZCFqOQ==\r\n";
                case 23:
                    return "Sec-WebSocket-Version: 13\r\n";
                case 24:
                    return "Content-Type: application/graphql\r\n";
                case 25:
                    return "\r\n";
                case 27:
                    return base64_decode('gY8=');
                case 28:
                    return base64_decode('d4gxHA==');
                case 29:
                    return base64_decode('Bv1Ubg6oSjwf7V1wGKhM');
                case 31:
                    // Write server response: {"data":{"hello":"world"}}
                    $this->assertEquals('gRp7ImRhdGEiOnsiaGVsbG8iOiJ3b3JsZCJ9fQ==', base64_encode($params[0]));
                    return $default($params);
                default:
                    return $default($params);
            }
        });

        $gqlConfig = $this->getGqlConfig();

        $server = new Server(8081, streamFactory: new StreamFactory());
        $server->addMiddleware(new Middleware($gqlConfig));
        $server->onText(function ($server, $connection, $message) {
            $this->assertEquals('query { hello }', $message->getContent());
            $server->stop();
        });
        $server->start();
        $server->disconnect();
    }

    public function testContentBatch(): void
    {
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default, object $instance) {
            switch ($counter) {
                case 8:
                    return $instance;
                case 17:
                    return "GET / HTTP/1.1\r\n";
                case 18:
                    return "Host: 127.0.0.1\r\n";
                case 19:
                    return "User-Agent: websocket-client-php\r\n";
                case 20:
                    return "Connection: Upgrade\r\n";
                case 21:
                    return "Upgrade: websocket\r\n";
                case 22:
                    return "Sec-WebSocket-Key: cktLWXhUdDQ2OXF0ZCFqOQ==\r\n";
                case 23:
                    return "Sec-WebSocket-Version: 13\r\n";
                case 24:
                    return "Content-Type: application/json\r\n";
                case 25:
                    return "\r\n";
                case 27:
                    return base64_decode('ga0=');
                case 28:
                    return base64_decode('MTIzNA==');
                case 29:
                    return base64_decode('akkRRURXQU0TCBFPEVpWWF1dE0kTTx9PE0NGUUNLEQ4TSRNcVF5fWxFPEUls');
                case 31:
                    // Write server response: [{"data":{"hello":"world"}},{"data":{"hello":"world"}}]
                    $this->assertEquals(
                        'gTdbeyJkYXRhIjp7ImhlbGxvIjoid29ybGQifX0seyJkYXRhIjp7ImhlbGxvIjoid29ybGQifX1d',
                        base64_encode($params[0])
                    );
                    return $default($params);
                default:
                    return $default($params);
            }
        });

        $gqlConfig = $this->getGqlConfig();
        $gqlConfig->setQueryBatching(true);

        $server = new Server(8081, streamFactory: new StreamFactory());
        $server->addMiddleware(new Middleware($gqlConfig));
        $server->onText(function ($server, $connection, $message) {
            $this->assertEquals('[{"query":"{ hello }"},{"query":"{ hello }"}]', $message->getContent());
            $server->stop();
        });
        $server->start();
        $server->disconnect();
    }

    public function testOnRequestCallback(): void
    {
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default, object $instance) {
            switch ($counter) {
                case 8:
                    return $instance;
                case 17:
                    return "GET / HTTP/1.1\r\n";
                case 18:
                    return "Host: 127.0.0.1\r\n";
                case 19:
                    return "User-Agent: websocket-client-php\r\n";
                case 20:
                    return "Connection: Upgrade\r\n";
                case 21:
                    return "Upgrade: websocket\r\n";
                case 22:
                    return "Sec-WebSocket-Key: cktLWXhUdDQ2OXF0ZCFqOQ==\r\n";
                case 23:
                    return "Sec-WebSocket-Version: 13\r\n";
                case 24:
                    return "Content-Type: application/json\r\n";
                case 25:
                    return "\r\n";
                case 27:
                    return base64_decode('gZU=');
                case 28:
                    return base64_decode('89kk+g==');
                case 29:
                    return base64_decode('iPtVj5arXdjJ+1/am7xIlpz5WdiO');
                case 32:
                    // Write server response: {"data":{"hello":"world"}}
                    $this->assertEquals('gRp7ImRhdGEiOnsiaGVsbG8iOiJ3b3JsZCJ9fQ==', base64_encode($params[0]));
                    return $default($params);
                default:
                    return $default($params);
            }
        });

        $gqlConfig = $this->getGqlConfig();

        $server = new Server(8081, streamFactory: new StreamFactory());
        $server->addMiddleware(new Middleware($gqlConfig, function (Operation $operation): void {
            $this->assertInstanceOf(Operation::class, $operation);
            $this->assertTrue($operation->isExecutable());
            $this->assertTrue($operation->execute());
            $this->assertEquals(['hello'], $operation->getRootFields());
        }));
        $server->onText(function ($server, $connection, $message) {
            $this->assertEquals('{"query":"{ hello }"}', $message->getContent());
            $server->stop();
        });
        $server->start();
        $server->disconnect();
    }

    public function testInvalidContentType(): void
    {
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default, object $instance) {
            switch ($counter) {
                case 8:
                    return $instance;
                case 17:
                    return "GET / HTTP/1.1\r\n";
                case 18:
                    return "Host: 127.0.0.1\r\n";
                case 19:
                    return "User-Agent: websocket-client-php\r\n";
                case 20:
                    return "Connection: Upgrade\r\n";
                case 21:
                    return "Upgrade: websocket\r\n";
                case 22:
                    return "Sec-WebSocket-Key: cktLWXhUdDQ2OXF0ZCFqOQ==\r\n";
                case 23:
                    return "Sec-WebSocket-Version: 13\r\n";
                case 24:
                    return "Content-Type: application/invalid\r\n";
                case 25:
                    return "\r\n";
                case 26:
                    // Write server response
                    $expect = "HTTP/1.1 415 Unsupported Media Type\r\n"
                        . "Upgrade: websocket\r\n"
                        . "Connection: Upgrade\r\n"
                        . "Sec-WebSocket-Accept: YmysboNHNoWzWVeQpduY7xELjgU=\r\n"
                        . "\r\n";
                    $this->assertEquals($expect, $params[0]);
                    return $default($params);
                default:
                    return $default($params);
            }
        });

        $gqlConfig = $this->getGqlConfig();

        $server = new Server(8081, streamFactory: new StreamFactory());
        $server->addMiddleware(new Middleware($gqlConfig));
        $server->onError(function ($server, $connection, $message) {
            $server->stop();
        });
        $server->start();
        $server->disconnect();
    }

    public function testMissingSchema(): void
    {
        $gqlConfig = ServerConfig::create([]);
        $server = new Server(8081, streamFactory: new StreamFactory());
        $this->expectException(InvariantViolation::class);
        $this->expectExceptionMessage('Schema is required for the server');
        $server->addMiddleware(new Middleware($gqlConfig));
    }

    public function testBadJsonError(): void
    {
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default, object $instance) {
            switch ($counter) {
                case 8:
                    return $instance;
                case 16:
                    $this->connection = $params[0];
                    return $default($params);
                case 17:
                    return "GET / HTTP/1.1\r\n";
                case 18:
                    return "Host: 127.0.0.1\r\n";
                case 19:
                    return "User-Agent: websocket-client-php\r\n";
                case 20:
                    return "Connection: Upgrade\r\n";
                case 21:
                    return "Upgrade: websocket\r\n";
                case 22:
                    return "Sec-WebSocket-Key: cktLWXhUdDQ2OXF0ZCFqOQ==\r\n";
                case 23:
                    return "Sec-WebSocket-Version: 13\r\n";
                case 24:
                    return "Content-Type: application/json\r\n";
                case 25:
                    return "\r\n";
                case 27:
                    return base64_decode('gZY=');
                case 28:
                    return base64_decode('YWJjZA==');
                case 29:
                    return base64_decode('GkAKChcDDw0FQFlGGkILAQ0ODEQcHw==');
                case 30:
                    // Write close frame with status 1007 Invalid Payload Data (JSON error)
                    $this->assertEquals('iAwD70pTT04gZXJyb3I=', base64_encode($params[0]));
                    return $default($params);
                case 35:
                    /** @var SocketStream $connection */
                    $connection = $this->connection;
                    $selected = new StreamCollection();
                    $selected->attach($connection, '*/connection/<unknown>/<unknown>');
                    return $selected;
                case 38:
                    return base64_decode('iIA=');
                case 39:
                    return base64_decode('YWJjZA==');
                default:
                    return $default($params);
            }
        });

        $gqlConfig = $this->getGqlConfig();

        $server = new Server(8081, streamFactory: new StreamFactory());
        $server->addMiddleware(new CloseHandler());
        $server->addMiddleware(new Middleware($gqlConfig));
        $server->onText(function ($server, $connection, $message) {
            $this->assertEquals('{"invalid":"{ hello }"}', $message->getContent());
        });
        $server->onDisconnect(function ($server, $connection) {
            $server->stop();
        });
        $server->onError(function ($server, $connection, $exception) {
            $this->assertInstanceOf(CloseException::class, $exception);
            $this->assertEquals('JSON error', $exception->getMessage());
            $this->assertEquals(1007, $exception->getCloseStatus());
        });
        $server->start();
        $server->disconnect();
    }

    public function testInternalError(): void
    {
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default, object $instance) {
            switch ($counter) {
                case 8:
                    return $instance;
                case 16:
                    $this->connection = $params[0];
                    return $default($params);
                case 17:
                    return "GET / HTTP/1.1\r\n";
                case 18:
                    return "Host: 127.0.0.1\r\n";
                case 19:
                    return "User-Agent: websocket-client-php\r\n";
                case 20:
                    return "Connection: Upgrade\r\n";
                case 21:
                    return "Upgrade: websocket\r\n";
                case 22:
                    return "Sec-WebSocket-Key: cktLWXhUdDQ2OXF0ZCFqOQ==\r\n";
                case 23:
                    return "Sec-WebSocket-Version: 13\r\n";
                case 24:
                    return "Content-Type: application/json\r\n";
                case 25:
                    return "\r\n";
                case 27:
                    return base64_decode('gZU=');
                case 28:
                    return base64_decode('89kk+g==');
                case 29:
                    return base64_decode('iPtVj5arXdjJ+1/am7xIlpz5WdiO');
                default:
                    return $default($params);
            }
        });

        $gqlConfig = $this->getGqlConfig();
        $gqlConfig->setContext(function () {
            throw new Exception('Execution mock error');
        });

        $server = new Server(8081, streamFactory: new StreamFactory());
        $server->addMiddleware(new CloseHandler());
        $server->addMiddleware(new Middleware($gqlConfig));
        $server->onText(function ($server, $connection, $message) {
            $this->assertEquals('{"query":"{ hello }"}', $message->getContent());
        });
        $server->onError(function ($server, $connection, $exception) {
            $this->assertInstanceOf(ConnectionFailureException::class, $exception);
            $server->stop();
        });
        $server->start();
        $server->disconnect();
    }

    public function testClientIgnore(): void
    {
        $lastWsKey = null;
        Mock::setCallback(function (int $counter, string $method, array $params, Closure $default) use (&$lastWsKey) {
            switch ($counter) {
                case 16:
                    preg_match('/Sec-WebSocket-Key: ([\S]*)\r\n/', $params[0], $m);
                    $lastWsKey = $m[1] ?? null;
                    return $default($params);
                case 17:
                    return "HTTP/1.1 101 Switching Protocols\r\n";
                case 18:
                    return "Upgrade: websocket\r\n";
                case 19:
                    return "Connection: Upgrade\r\n";
                case 20:
                    $wsKeyRes = base64_encode(pack('H*', sha1($lastWsKey . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11')));
                    return "Sec-WebSocket-Accept: {$wsKeyRes}\r\n";
                case 21:
                    return "\r\n";
                case 23:
                    return base64_decode('ios=');
                case 24:
                    return base64_decode('AQEBAQ==');
                case 25:
                    return base64_decode('UmRzd2RzIXFob2Y=');
                default:
                    return $default($params);
            }
        });

        $gqlConfig = $this->getGqlConfig();

        $client = new Client('ws://localhost:8000/my/mock/path', streamFactory: new StreamFactory());
        $client->addMiddleware(new Middleware($gqlConfig));
        $client->addHeader('Content-Type', 'application/json');

        $client->connect();
        $message = $client->receive();
        $this->assertEquals('Server ping', $message->getContent());
        $client->disconnect();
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
