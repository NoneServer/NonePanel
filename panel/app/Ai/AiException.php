<?php

namespace App\Ai;

/** transient: sağlayıcı geçici olarak yanıt vermedi (aşırı yük, kota, ağ) — yedek modelle denenebilir */
class AiException extends \RuntimeException
{
    public function __construct(string $message = '', public readonly bool $transient = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
