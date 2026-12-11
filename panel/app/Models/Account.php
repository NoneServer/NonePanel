<?php

namespace App\Models;

use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Account extends Model implements AuthenticatableContract
{
    use Authenticatable;

    // müşteri paneli girişi (karar #89): parola panelde bcrypt olarak; SFTP parolasıyla aynı tutulur
    public function getAuthPasswordName()
    {
        return 'panel_password';
    }

    protected $hidden = ['panel_password'];

    public function getRememberTokenName()
    {
        return ''; // "beni hatırla" yok
    }

    protected $fillable = ['username', 'domain', 'package_id', 'email', 'php', 'uid', 'status', 'suspend_reason', 'created_by',
        'billing_cycle', 'starts_at', 'expires_at', 'on_expire', 'grace_days', 'expired_suspended', 'features'];

    public const CYCLES = ['none' => 'Süresiz', 'monthly' => 'Aylık', 'yearly' => 'Yıllık', 'custom' => 'Özel tarih'];

    protected function casts(): array
    {
        return ['starts_at' => 'date', 'expires_at' => 'date', 'expired_suspended' => 'boolean', 'grace_days' => 'integer', 'features' => 'array'];
    }

    /** Bitişe kalan gün (negatif: geçti). Süresizse null */
    public function daysLeft(): ?int
    {
        return $this->expires_at ? (int) now()->startOfDay()->diffInDays($this->expires_at->copy()->startOfDay(), false) : null;
    }

    /** Dönem kadar uzatır: süresi geçmişse bugünden, geçmemişse mevcut bitişten itibaren */
    public function extend(string $by): void
    {
        $from = $this->expires_at && $this->expires_at->isFuture() ? $this->expires_at->copy() : now()->startOfDay();
        $this->expires_at = $by === 'year' ? $from->addYearNoOverflow() : $from->addMonthNoOverflow();
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }
}
