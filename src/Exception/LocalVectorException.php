<?php

declare(strict_types=1);

namespace LocalVector\Exception;

use RuntimeException;
use Throwable;

class LocalVectorException extends RuntimeException
{
    public function __construct(string $message = '', int $code = 0, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }

    public static function fromErrorResponse(string $errorCode, string $message, int $httpStatus): self
    {
        return match (true) {
            $httpStatus === 401 || $httpStatus === 403 => new AuthenticationException($message, $httpStatus),
            $httpStatus === 404 => new NotFoundException($message, $httpStatus),
            $httpStatus >= 400 && $httpStatus < 500 => new ValidationException($message, $httpStatus, $errorCode),
            default => new ServerException($message, $httpStatus),
        };
    }
}
