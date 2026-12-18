<?php

use Phrity\WebSocket\GraphQL\{
    Operation,
    Middleware,
};
use WebSocket\Connection;
use WebSocket\Server;
use WebSocket\Message\Text;
use WebSocket\Exception\ExceptionInterface;
use WebSocket\Middleware\{
    CloseHandler,
    PingResponder,
};
use GraphQL\Server\{
    Helper,
    RequestError,
    ServerConfig,
    OperationParams,
};
use GraphQL\Error\{
    ClientAware,
    DebugFlag,
};
use GraphQL\Type\{
    Schema,
    SchemaConfig,
};
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use Phrity\Logger\Console\{
    ConsoleLogger,
    Verbosity,
};

require __DIR__ . '/../vendor/autoload.php';

echo "# GraphQL server! [phrity/websocket-graphql]\n";

// Server options specified or default
/**
 * @var array{
 *     port: int<1, 32768>,
 *     ssl: bool,
 *     timeout: int<0, max>|float,
 *     framesize: int<1, max>,
 *     connections: int<0, max>|null,
 *     deflate: bool,
 * } $options
 */
$options = array_merge([
    'port'  => 80,
], getopt('', ['port:', 'ssl', 'timeout:', 'framesize:', 'connections:']));

$manager = (object)['subscriptions' => [], 'time' => time()];

// Initiate server.
try {
    $query = new ObjectType([
        'name' => 'Query',
        'fields' => [
            'hello' => [
                'type' => Type::string(),
                'args' => [],
                'resolve' => function ($objectValue, $args, $uow, $resolverInfo) {
                    return "subscriber";
                },
            ],
            'again' => [
                'type' => Type::string(),
                'args' => [],
                'resolve' => function ($objectValue, $args, $uow, $resolverInfo) {
                    return "subscriber again";
                },
            ],
        ],
    ]);
    $mutation = new ObjectType([
        'name' => 'Mutation',
        'fields' => [
            'hello' => [
                'type' => Type::string(),
                'args' => [],
                'resolve' => function ($objectValue, $args, $uow, $resolverInfo) {
                    return "subscriber";
                },
            ],
            'again' => [
                'type' => Type::string(),
                'args' => [],
                'resolve' => function ($objectValue, $args, $uow, $resolverInfo) {
                    return "subscriber again";
                },
            ],
        ],
    ]);
    $subscription = new ObjectType([
        'name' => 'Subscription',
        'fields' => [
            'hello' => [
                'type' => Type::string(),
                'args' => [],
                'resolve' => function ($objectValue, $args, $uow, $resolverInfo) {
                    return "subscriber";
                },
            ],
            'again' => [
                'type' => Type::string(),
                'args' => [],
                'resolve' => function ($objectValue, $args, $uow, $resolverInfo) {
                    sleep(3);
                    return "subscriber again";
                },
            ],
        ],
    ]);
    $schemaConfig = SchemaConfig::create()
        ->setQuery($query)
        ->setMutation($mutation)
        ->setSubscription($subscription);
    $serverConfig = ServerConfig::create(['schema' => new Schema($schemaConfig)]);

    $server = new Server($options['port'], !empty($options['ssl']));
    $server
        ->addMiddleware(new CloseHandler())
        ->addMiddleware(new PingResponder())
        ->addMiddleware(new Middleware($serverConfig, function (Operation $operation) use ($manager) {
            if ($operation->getType() === 'subscription') {
                echo "# Add subscription: {$operation->getType()}\n";
                $manager->subscriptions[] = $operation;
            } else {
                $operation->execute();
            }
        }))
        ->onTick(function () use ($manager) {
            if (time() > $manager->time + 5) {
                $count = count($manager->subscriptions);
                echo "# Running {$count} subscriptions\n";
                foreach ($manager->subscriptions as $i => $operation) {
                    if (!$operation->isExecutable()) {
                        unset($manager->subscriptions[$i]);
                        continue;
                    }
                    $operation->execute(true);
                }
                $manager->time = time();
            }
        })
        ;

    if (class_exists(ConsoleLogger::class)) {
        $server->setLogger(new ConsoleLogger(format: '{level} | {message}', cliOptions: true));
        echo "# Using logger\n";
    }
    if (isset($options['timeout'])) {
        $server->setTimeout($options['timeout']);
        echo "# Set timeout: {$options['timeout']}\n";
    }
    if (isset($options['framesize'])) {
        $server->setFrameSize($options['framesize']);
        echo "# Set frame size: {$options['framesize']}\n";
    }
    if (isset($options['connections'])) {
        $server->setMaxConnections($options['connections']);
        echo "# Set max connections: {$options['connections']}\n";
    }

    echo "# Listening on port {$server->getPort()}\n";
    $server->onError(function (Server $server, Connection|null $connection, ExceptionInterface $exception) {
        echo "> Error: {$exception->getMessage()}\n";
    });
    $server->onText(function (Server $server, Connection|null $connection, Text $message) {
        echo "> Query: {$message->getContent()}\n";
    });
    $server->start();
} catch (Throwable $e) {
    echo "# ERROR: {$e->getMessage()}\n\n{$e}\n";
}
