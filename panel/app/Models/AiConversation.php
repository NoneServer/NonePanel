<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Asistan sohbeti (karar #114). messages: sağlayıcıdan bağımsız biçim (App\Ai\Provider) */
class AiConversation extends Model
{
    protected $fillable = ['owner_type', 'owner_id', 'title', 'provider', 'model', 'messages', 'pending', 'steps', 'tokens_in', 'tokens_out'];

    protected function casts(): array
    {
        return ['messages' => 'array', 'pending' => 'array'];
    }

    public function scopeOwnedBy($q, string $type, int $id)
    {
        return $q->where('owner_type', $type)->where('owner_id', $id);
    }
}
