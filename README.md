<p align="center"><img src="docs/logotype.png" alt="Phrity Websocket GraphQL" width="100%"></p>

# Websocket GraphQL Server for PHP

[![Build Status](https://github.com/sirn-se/phrity-websocket-graphql/actions/workflows/acceptance.yml/badge.svg)](https://github.com/sirn-se/phrity-websocket-graphql/actions)

This library provides a GraphQL server over WebSocket.

It connects two popular and well developed libraries to achieve a competent and highly configurable server.

- [phrity/websocket](https://packagist.org/packages/phrity/websocket) for WebSocket server
- [webonyx/graphql-php](https://packagist.org/packages/webonyx/graphql-php) for GraphQL API

## Installing

Preferred way to install is with [Composer](https://getcomposer.org/).
```
composer require phrity/websocket-graphql
```

## Setup

You only need to create a GraphQL server config and add it to the middleware provided by this library.

```php
// Setup GraphQL server configuration with schema etc
$serverConfig = GraphQL\Server\ServerConfig::create([
    'schema' => $schema,
]);

// Setup WebSocket server with the GraphQL middleware
$server = new WebSocket\Server($port, $ssl);
$server
    ->addMiddleware(new WebSocket\Middleware\CloseHandler())
    ->addMiddleware(new WebSocket\Middleware\PingResponder())
    ->addMiddleware(new Phrity\WebSocket\GraphQL\Middleware($serverConfig))
    ;

// Run the server - the middleware will respond to requests
$server->start();
```

## Asynchronous execution (Subscriptions)

By default the Middleware will respond immediately, as on calling a HTTP based server.
The benefit of running GraphQL over WebSocket is that it allows asynchronous execution.

By adding a callback function to Middleware, it will receive an Operation wrapper when a request is received. The Operation will **not** execute automatically but can be stored away for later use. It may also be executed multiple time, as expected of a Mutation query.

You will still need to implement how Operations are stored and triggered for execution.

```php

// Keeper of Operations
$manager = (object)['subscriptions' => []];

// Setup GraphQL server configuration with schema etc
$serverConfig = GraphQL\Server\ServerConfig::create([
    'schema' => $schema,
]);

$middleware = new Phrity\WebSocket\GraphQL\Middleware($serverConfig, function (Phrity\WebSocket\GraphQL\Operation $operation) use ($manager) {
    if ($operation->getType() === 'subscription') {
        // Add Operation to manager
        $manager->subscriptions[] = $operation;
    } else {
        // Execute directly
        $operation->execute();
    }
});

// Setup WebSocket server with the GraphQL middleware
$server = new WebSocket\Server($port, $ssl);
$server
    ->addMiddleware(new WebSocket\Middleware\CloseHandler())
    ->addMiddleware(new WebSocket\Middleware\PingResponder())
    ->addMiddleware($middleware)
    ->onTick(function () use ($manager) {
        // Go through stored Operations
        foreach ($manager->subscriptions as $i => $operation) {
            // If no longer executable, remove in from storage
            if (!$operation->isExecutable()) {
                unset($manager->subscriptions[$i]);
                continue;
            }
            // Execute, with keepOpen=true it can be executaed again
            $operation->execute(true);
        }
    })
    ;

// Run the server - the middleware will respond to requests
$server->start();
```