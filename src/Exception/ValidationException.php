<?php

declare(strict_types=1);

namespace LocalVector\Exception;

class ValidationException extends LocalVectorException
{
    public function __construct(
        string $message,
        int $code = 0,
        private readonly string $errorCode = '',
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
