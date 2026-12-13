<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Destek talebi (karar #116) */
class SupportTicket extends Model
{
    public const CATEGORIES = ['technical' => 'Teknik', 'billing' => 'Fatura ve ödeme', 'general' => 'Genel'];
    public const PRIORITIES = ['low' => 'Düşük', 'normal' => 'Normal', 'high' => 'Yüksek'];
    public const STATUSES = ['open' => 'Yanıt bekliyor', 'answered' => 'Yanıtlandı', 'closed' => 'Kapalı'];

    protected $fillable = ['account_id', 'subject', 'category', 'priority', 'status', 'domain', 'assigned_to', 'last_reply_at', 'last_reply_by', 'closed_at'];

    protected function casts(): array
    {
        return ['last_reply_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class, 'ticket_id')->orderBy('id');
    }

    /** Müşteriye görünen mesajlar (iç notlar HİÇBİR zaman) */
    public function publicMessages(): HasMany
    {
        return $this->messages()->where('internal', false);
    }

    public function number(): string
    {
        return '#'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }
}
