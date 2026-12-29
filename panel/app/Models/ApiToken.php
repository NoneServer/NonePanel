<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** API anahtarı (karar #100). Biçim: np_<önek>_<gizli>; veritabanında yalnızca SHA-256 karması. */
class ApiToken extends Model
{
    /** yetki → [ad, açıklama] */
    public const ABILITIES = [
        'accounts:read' => ['Hesapları görüntüleme', 'Hesap listesi ve hesap ayrıntısı.'],
        'accounts:write' => ['Hesap açma ve yönetme', 'Hesap açma, askıya alma/açma, parola, paket değişikliği.'],
        'accounts:delete' => ['Hesap silme', 'Hesabı ve dosyalarını siler (dosyalar karantinaya alınır).'],
        'accounts:login' => ['Müşteri paneline giriş bağlantısı', 'Tek kullanımlık, 60 saniyelik müşteri paneli giriş adresi üretir (faturalama sistemindeki "panele git" düğmesi için).'],
        'packages:read' => ['Paketleri görüntüleme', 'Paket listesi.'],
        'orders:read' => ['Siparişleri görüntüleme', 'Faturalama siparişleri ve durumları.'],
        'orders:write' => ['Sipariş oluşturma', 'Yeni hesap ya da süre uzatma siparişi oluşturur ve ödeme bağlantısını döner; kendi ödeme sisteminden gelen ödemeyi "ödendi" olarak bildirir.'],
        'server:read' => ['Sunucu durumu', 'Sürüm, yük, bellek ve disk özeti.'],
        'domains:read' => ['Alan adlarını görüntüleme', 'Hesabın ek ve alt alan adları.'],
        'domains:write' => ['Alan adı ekleme ve kaldırma', 'Hesaba ek alan adı / alt alan adı ekleme ve kaldırma.'],
        'ssl:read' => ['SSL durumunu görüntüleme', 'Hesabın sertifikaları ve bitiş tarihleri.'],
        'ssl:write' => ['SSL sertifikası alma', 'Let\'s Encrypt sertifikası alma ve yenileme.'],
        'dns:read' => ['DNS bölgelerini görüntüleme', 'Bölge listesi ve kayıtlar.'],
        'dns:write' => ['DNS kayıtlarını değiştirme', 'Bir bölgede kayıt kümesi ekleme, değiştirme ve silme.'],
        'databases:read' => ['Veritabanlarını görüntüleme', 'Hesabın veritabanları ve kullanıcıları.'],
        'databases:write' => ['Veritabanı açma ve silme', 'Veritabanı ve kullanıcısı açma, silme.'],
        'mail:read' => ['E-posta kutularını görüntüleme', 'Hesabın e-posta kutuları ve kullanımı (parolalar asla dönmez).'],
        'mail:write' => ['E-posta kutusu açma ve silme', 'E-posta kutusu açma ve silme.'],
        'backup:read' => ['Yedekleri görüntüleme', 'Yedekleme ayarlarının özeti ve alınmış yedekler.'],
        'backup:write' => ['Yedek başlatma', 'Sunucu yedeğini hemen başlatma (tüm hesaplar ya da seçilenler).'],
        'jobs:read' => ['Süren işleri görüntüleme', 'Arka plandaki işler ve ilerlemesi (yedek, güncelleme, tarama…).'],
        'mcp:read' => ['MCP: okuma araçları', 'Claude, Cursor gibi yapay zekâ istemcileri MCP ile sunucu durumuna, günlüklere, hesaplara ve güvenlik olaylarına bakabilir (gizli değerler maskelenir).'],
        'mcp:write' => ['MCP: değişiklik araçları', 'MCP istemcisi servis yeniden başlatma, SSL alma, IP engelleme gibi değişiklikleri de yapabilir (silme işlemleri yok). mcp:read ile birlikte verilmeli.'],
    ];

    protected $fillable = ['name', 'prefix', 'hash', 'abilities', 'allowed_ips', 'rate_limit', 'expires_at', 'created_by'];

    protected $hidden = ['hash'];

    protected function casts(): array
    {
        return ['abilities' => 'array', 'allowed_ips' => 'array', 'expires_at' => 'datetime', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** yeni anahtar üretir; düz metin yalnızca dönüş değerinde bulunur */
    public static function issue(string $name, array $abilities, array $ips, ?\DateTimeInterface $expires, ?int $by): array
    {
        do {
            $prefix = strtolower(Str::random(8));
        } while (static::where('prefix', $prefix)->exists());
        $secret = Str::random(40);
        $plain = 'np_'.$prefix.'_'.$secret;
        $t = static::create(['name' => $name, 'prefix' => $prefix, 'hash' => hash('sha256', $plain), 'abilities' => array_values($abilities),
            'allowed_ips' => $ips ?: null, 'expires_at' => $expires, 'created_by' => $by]);

        return [$t, $plain];
    }

    public static function findPlain(string $plain): ?self
    {
        if (! preg_match('/^np_([a-z0-9]{8})_[A-Za-z0-9]{40}$/', $plain, $m)) {
            return null;
        }
        $t = static::where('prefix', $m[1])->first();

        return $t && hash_equals($t->hash, hash('sha256', $plain)) ? $t : null;
    }

    public function usable(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function can(string $ability): bool
    {
        return in_array($ability, $this->abilities ?? [], true);
    }

    public function allowsIp(string $ip): bool
    {
        $list = $this->allowed_ips ?? [];
        if (! $list) {
            return true;
        }
        foreach ($list as $net) {
            if (\Symfony\Component\HttpFoundation\IpUtils::checkIp($ip, $net)) {
                return true;
            }
        }

        return false;
    }
}
