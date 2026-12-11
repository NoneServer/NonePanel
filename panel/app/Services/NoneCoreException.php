<?php

namespace App\Services;

use RuntimeException;
use Throwable;

class NoneCoreException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, int $code = 0, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
