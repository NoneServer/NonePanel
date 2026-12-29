<?php

namespace App\Models;

use App\Services\Broker;

/**
 * Müşteri sürecinde asistan sohbeti (karar #158): ai_conversations tablosuna müşteri sürecinin erişimi yok; kayıt aracı
 * üzerinden, yalnızca belirteçteki hesabın sohbetlerine yapılır.
 */
class BrokeredConversation extends AiConversation
{
    public static function fromRaw(?array $raw): ?self
    {
        return $raw ? (new self)->newFromBuilder($raw) : null;
    }

    public function save(array $options = [])
    {
        $keys = ['title', 'provider', 'model', 'messages', 'pending', 'steps', 'tokens_in', 'tokens_out'];
        $raw = Broker::call('ai.conv.save', ['id' => (int) $this->getKey(), 'attrs' => (object) array_intersect_key($this->getAttributes(), array_flip($keys))], 30)['conv'] ?? null;
        if (is_array($raw)) {
            $this->setRawAttributes($raw, true);
            $this->exists = true;
        }

        return true;
    }
}
