<?php

use Phrity\WebSocket\GraphQL\{
    Middleware,
    Operation,
};
use WebSocket\Connection;
use WebSocket\Server;
use WebSocket\Message\Text;
use WebSocket\Exception\ExceptionInterface;
use WebSocket\Middleware\{
    CloseHandler,
    PingResponder,
};
use GraphQL\Server\ServerConfig;
use GraphQL\Type\{
    Schema,
    SchemaConfig,
};
use GraphQL\Type\Definition\{
    ObjectType,
    Type,
};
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
 *     interval: int<1, max>|null,
 *     batching: bool,
 * } $options
 */
$options = array_merge([
    'port'  => 80,
    'interval' => 10,
], getopt('', ['port:', 'ssl', 'timeout:', 'framesize:', 'connections:', 'interval:', 'batching']));

$manager = (object)['subscriptions' => [], 'time' => time()];

// Initiate server.
try {
    $query = new ObjectType([
        'name' => 'Query',
        'fields' => [
            'string' => [
                'type' => Type::string(),
                'args' => [],
                'resolve' => function ($objectValue, $args, $uow, $resolverInfo) {
                    return "subscriber";
                },
            ],
            'number' => [
                'type' => Type::int(),
                'args' => [],
                'resolve' => function ($objectValue, $args, $uow) {
                    return 1234;
                },
            ],
        ],
    ]);
    $mutation = new ObjectType([
        'name' => 'Mutation',
        'fields' => [
            'string' => [
                'type' => Type::string(),
                'args' => [],
                'resolve' => function ($objectValue, $args, $uow) {
                    return "hello mutation";
                },
            ],
            'number' => [
                'type' => Type::int(),
                'args' => [],
                'resolve' => function ($objectValue, $args, $uow) {
                    return 5678;
                },
            ],
        ],
    ]);
    $subscription = new ObjectType([
        'name' => 'Subscription',
        'fields' => [
            'string' => [
                'type' => Type::string(),
                'args' => [],
                'resolve' => function ($objectValue, $args, $uow) {
                    return "hello subscription";
                },
            ],
            'number' => [
                'type' => Type::int(),
                'args' => [],
                'resolve' => function ($objectValue, $args, $uow) {
                    return 9012;
                },
            ],
        ],
    ]);
    $schemaConfig = SchemaConfig::create()
        ->setQuery($query)
        ->setMutation($mutation)
        ->setSubscription($subscription);
    $serverConfig = ServerConfig::create(['schema' => new Schema($schemaConfig)])
        ->setQueryBatching(isset($options['batching']));

    $operations = (object)['subscriptions' => [], 'next' => time() + $options['interval']];

    $operator = function (Operation $operation) use ($operations) {
        $type = $operation->getType();
        $type = is_array($type) ? $type : [$type];
        if (in_array('subscription', $type)) {
            // Add Operation for later
            $operations->subscriptions[] = $operation;
        } else {
            // Execute directly
            $operation->execute();
        }
    };
    $resolver = function () use ($operations, $options) {
        if ($operations->next > time()) {
            return;
        }
        foreach ($operations->subscriptions as $i => $operation) {
            // If no longer executable, remove in from storage
            if (!$operation->isExecutable()) {
                unset($operationa->subscriptions[$i]);
                continue;
            }
            // Execute, with keepOpen=true it can be executaed again
            $operation->execute(true);
        }
        $operations->next = time() + $options['interval'];
    };

    $server = new Server($options['port'], isset($options['ssl']));
    $server
        ->addMiddleware(new CloseHandler())
        ->addMiddleware(new PingResponder())
        ->addMiddleware(new Middleware($serverConfig, $operator))
        ->onTick($resolver)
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
