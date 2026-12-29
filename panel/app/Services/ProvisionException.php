<?php

namespace App\Services;

/** Hesap açılamadı: API hata kodu, ileti ve alan hataları */
class ProvisionException extends \RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly array $fields = [])
    {
        parent::__construct($message);
    }
}
