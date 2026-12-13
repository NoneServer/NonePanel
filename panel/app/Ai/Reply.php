<?php

namespace App\Ai;

/** Sağlayıcıdan bağımsız model yanıtı */
final class Reply
{
    /**
     * @param  array<int, array{id: string, name: string, args: array}>  $calls
     * @param  mixed  $raw  sağlayıcıya aynen geri gönderilmesi gereken içerik (Gemini düşünce imzaları)
     */
    public function __construct(
        public string $text,
        public array $calls = [],
        public mixed $raw = null,
        public int $in = 0,
        public int $out = 0,
    ) {}
}
