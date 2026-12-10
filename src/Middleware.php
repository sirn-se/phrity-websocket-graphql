<?php

namespace Phrity\WebSocket\GraphQL;

use Closure;
use GraphQL\Server\{
    ServerConfig,
    OperationParams,
};
use JsonException;
use Psr\Http\Message\{
    MessageInterface,
    ResponseInterface,
    ServerRequestInterface,
};
use Psr\Log\LoggerAwareInterface;
use RuntimeException;
use Stringable;
use Throwable;
use WebSocket\Connection;
use WebSocket\Message\{
    Message,
    Text,
};
use WebSocket\Middleware\{
    ProcessIncomingInterface,
    ProcessStack,
    ProcessHttpIncomingInterface,
    ProcessHttpOutgoingInterface,
    ProcessHttpStack,
};
use WebSocket\Exception\{
    CloseException,
};
use WebSocket\Trait\{
    StringableTrait,
};

class Middleware implements
    ProcessIncomingInterface,
    ProcessHttpIncomingInterface,
    ProcessHttpOutgoingInterface,
    Stringable
{
    use StringableTrait;

    private OperationHelper $helper;
    /** @var null|Closure(Operation $operation): void $onRequest */
    private Closure|null $onRequest;

    /**
     * @param null|Closure(Operation $operation): void $onRequest
     */
    public function __construct(ServerConfig $serverConfig, Closure|null $onRequest = null)
    {
        $this->helper = new OperationHelper($serverConfig);
        $this->onRequest = $onRequest;
    }

    public function processHttpIncoming(
        ProcessHttpStack $stack,
        Connection $connection
    ): MessageInterface {
        $message = $stack->handleHttpIncoming();
        if (!$message instanceof ServerRequestInterface) {
            return $message;
        }
        preg_match('#application/(graphql|json)#', $message->getHeaderLine('Content-Type'), $m);
        $connection->setMeta('graphql.requestType', $m[1] ?? null);
        return $message;
    }

    public function processHttpOutgoing(
        ProcessHttpStack $stack,
        Connection $connection,
        MessageInterface $message
    ): MessageInterface {
        if (!$message instanceof ResponseInterface) {
            return $stack->handleHttpOutgoing($message);
        }
        if (!$connection->getMeta('graphql.requestType')) {
            return $stack->handleHttpOutgoing($message->withStatus(415));
        }
        return $stack->handleHttpOutgoing(
            $message->withHeader('Content-Type', 'application/graphql-response+json;charset=utf-8')
        );
    }

    public function processIncoming(ProcessStack $stack, Connection $connection): Message
    {
        try {
            /** @throws Throwable */

            $message = $stack->handleIncoming();

            if (!$message instanceof Text) {
                return $message; // No action
            }
            /** @var "graphql"|"json" $requestType */
            $requestType = $connection->getMeta('graphql.requestType');
            $params = match ($requestType) {
                'graphql' => ['query' => $message->getContent()],
                'json' => json_decode($message->getContent(), associative: true, flags: JSON_THROW_ON_ERROR),
            };
            $operation = $this->helper->createOperation($connection);
            $operation->prepare($params);
            if ($this->onRequest === null) {
                $operation->execute();
            } else {
                call_user_func($this->onRequest, $operation);
            }

            return $message;
        } catch (JsonException $e) {
            throw new CloseException('JSON error', 0, $e, status: 1007);
        }
    }
}
