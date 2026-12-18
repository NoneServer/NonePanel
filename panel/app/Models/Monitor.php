<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Site erişilebilirlik denetimi (karar #123) */
class Monitor extends Model
{
    protected $fillable = ['name', 'url', 'keyword', 'interval_min', 'timeout', 'insecure', 'enabled'];

    protected $casts = ['enabled' => 'bool', 'insecure' => 'bool', 'since' => 'datetime', 'last_checked_at' => 'datetime'];

    public function checks(): HasMany
    {
        return $this->hasMany(MonitorCheck::class);
    }

    /** NoneCore'dan gelen hata kodunun okunur hâli */
    public function errorText(): ?string
    {
        return match ($this->last_error) {
            null, '' => null,
            'dns' => __('Alan adı çözülemedi'),
            'timeout' => __('Zaman aşımı'),
            'refused' => __('Bağlantı reddedildi'),
            'tls' => __('SSL sertifikası geçersiz'),
            'http' => __('HTTP :c yanıtı', ['c' => $this->last_code]),
            'keyword' => __('Anahtar kelime sayfada yok'),
            'redirects' => __('Çok fazla yönlendirme'),
            default => __('Bağlanılamadı'),
        };
    }

    public function isDue(): bool
    {
        return $this->enabled && (! $this->last_checked_at || $this->last_checked_at->lte(now()->subMinutes(max(1, $this->interval_min))->addSeconds(10)));
    }
}
