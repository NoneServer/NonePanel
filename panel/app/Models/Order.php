<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Faturalama siparişi (0.1.7). Tutarlar kuruş/cent cinsinden tam sayı. */
class Order extends Model
{
    public const STATUSES = ['pending' => 'Ödeme bekliyor', 'paid' => 'Ödendi', 'completed' => 'Tamamlandı', 'failed' => 'Başarısız', 'cancelled' => 'İptal'];

    public const METHODS = ['iyzico' => 'iyzico', 'paytr' => 'PayTR', 'stripe' => 'Stripe', 'bank' => 'Havale / EFT', 'api' => 'API'];

    protected $fillable = ['number', 'token', 'kind', 'account_id', 'package_id', 'package_name', 'period', 'domain', 'customer', 'net', 'vat_rate', 'vat', 'total',
        'currency', 'status', 'method', 'provider_ref', 'ip', 'terms_accepted_at', 'paid_at', 'completed_at', 'error', 'notice', 'source'];

    protected function casts(): array
    {
        return ['customer' => 'array', 'terms_accepted_at' => 'datetime', 'paid_at' => 'datetime', 'completed_at' => 'datetime',
            'net' => 'integer', 'vat' => 'integer', 'total' => 'integer', 'vat_rate' => 'integer'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'pending';
    }
}
