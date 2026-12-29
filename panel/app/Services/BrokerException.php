<?php

namespace App\Services;

/** Aracı hatası (karar #158): doğrulama hatalarında alan → ileti listesi (fields) */
class BrokerException extends NoneCoreException
{
    public function __construct(string $errorCode, string $message, public readonly array $fields = [])
    {
        parent::__construct($errorCode, $message);
    }

    /** Alan hatalarını Livewire bileşenine aktarır; alan hatası yoksa false */
    public function toComponent(\Livewire\Component $c, array $map = []): bool
    {
        if (! $this->fields) {
            return false;
        }
        foreach ($this->fields as $f => $msgs) {
            foreach ((array) $msgs as $m) {
                $c->addError($map[$f] ?? $f, (string) $m);
            }
        }

        return true;
    }
}
