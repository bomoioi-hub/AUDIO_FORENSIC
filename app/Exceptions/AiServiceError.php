<?php

namespace App\Exceptions;

use RuntimeException;

class AiServiceError extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'unavailable', public readonly bool $retryable = true)
    {
        parent::__construct($message);
    }
}
