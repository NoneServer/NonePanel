<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Webhook (0.1.4): olaylar HMAC-SHA256 ile imzalanıp yöneticinin verdiği HTTPS adresine POST edilir. */
class Webhook extends Model
{
    /** olay → açıklama */
    public const EVENTS = [
        'account.created' => 'Hesap açıldı',
        'account.suspended' => 'Hesap askıya alındı',
        'account.unsuspended' => 'Hesap askıdan çıktı',
        'account.package_changed' => 'Hesabın paketi değişti',
        'account.deleted' => 'Hesap silindi',
        'alert.critical' => 'Kritik bildirim (servis çalışmıyor, disk doluyor, yedek başarısız…)',
        'alert.warning' => 'Uyarı bildirimi (SSL yenilenemedi, kaynak kullanımı yüksek…)',
        'alert.info' => 'Bilgi bildirimi (yeni sürüm, güvenlik güncellemesi, engellenen IP…)',
    ];

    protected $fillable = ['name', 'url', 'secret', 'events', 'enabled', 'created_by'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'events' => 'array', 'enabled' => 'boolean', 'last_at' => 'datetime'];
    }

    public static function newSecret(): string
    {
        return 'whsec_'.Str::random(40);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public function wants(string $event): bool
    {
        return $this->enabled && in_array($event, $this->events ?? [], true);
    }
}
