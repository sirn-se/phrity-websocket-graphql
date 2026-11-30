<?php

namespace Phrity\WebSocket\GraphQL;

use Exception;
use GraphQL\Error\Error;

class OperationException extends Exception
{
    /** @var list<Error> $errors */
    private array $errors;

    /**
     * @param list<Error> $errors
     */
    public function __construct(string $message, array $errors)
    {
        parent::__construct($message);
        $this->errors = $errors;
    }

    /**
     * @return list<Error> $errors
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
