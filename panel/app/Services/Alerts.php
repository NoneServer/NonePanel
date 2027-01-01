<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Notifications\PanelAlert;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/**
 * Bildirim kataloğu ve gönderimi (karar #53). Aynı olay (dedupe_key) yalnızca bir kez bildirilir;
 * anahtar olayın kendisini tanımlar (ör. "disk:alpha:2026-12-10" → günde en fazla bir kez).
 */
class Alerts
{
    /** olay → [ad, seviye, varsayılan e-posta] */
    public const EVENTS = [
        'account_expiring' => ['Hesap süresi doluyor', 'warning', true],
        'account_expired' => ['Hesap süresi doldu', 'critical', true],
        'account_delete_scheduled' => ['Hesap API ile silinmek üzere işaretlendi', 'warning', true], // 0.1.7
        'api_bulk_limit' => ['API toplu işlem sınırı aşıldı', 'critical', true],
        'order_created' => ['Yeni sipariş (faturalama)', 'info', true], // 0.1.8
        'order_paid' => ['Yeni ödeme (faturalama)', 'info', true],
        'order_failed' => ['Ödenen sipariş tamamlanamadı', 'critical', true],
        'account_disk' => ['Hesap disk kotası doluyor', 'warning', false],
        'server_disk' => ['Sunucu diski doluyor', 'critical', true],
        'service_failed' => ['Servis çalışmıyor', 'critical', true],
        'php_missing' => ['Hesabın PHP sürümü kurulu değil', 'critical', true],
        'ssl_expiring' => ['SSL sertifikası doluyor', 'critical', true],
        'ssl_renew_failed' => ['SSL yenileme başarısız', 'warning', true],
        'reconcile' => ['Sunucu kayıtlarla uyumsuz', 'critical', true],
        'security_updates' => ['Güvenlik güncellemesi var', 'info', false],
        'panel_update' => ['Yeni NonePanel sürümü', 'info', true],        // karar #126
        'panel_update_failed' => ['NonePanel güncellemesi başarısız', 'critical', true],
        'backup_failed' => ['Yedekleme başarısız', 'critical', true],
        'ip_banned' => ['IP adresleri otomatik engellendi', 'info', false],
        'reboot_required' => ['Yeniden başlatma gerekiyor', 'info', false],
        'ticket_new' => ['Yeni destek talebi', 'info', true],
        'ticket_reply' => ['Destek talebine müşteri yanıtı', 'info', true],
        'vendor_reply' => ['NonePanel desteğinden yanıt', 'info', true], // karar #145
        'login_new_device' => ['Yeni cihazdan panel girişi', 'info', false], // e-posta ayrıca yalnızca giriş yapan yöneticiye (#104)
        'site_down' => ['Site erişilemiyor', 'critical', true],   // izleme (#123)
        'site_up' => ['Site yeniden erişilebilir', 'info', true],
        'resource_high' => ['Sunucu kaynak kullanımı yüksek', 'warning', true],
        'watchdog_restart' => ['Bekçi çöken servisi yeniden başlattı', 'info', false],   // 0.1.4
        'watchdog_gave_up' => ['Bekçi servisi ayağa kaldıramadı', 'critical', true],
    ];

    public static function mailEnabled(string $event): bool
    {
        $on = Setting::get('notify.mail_events');
        $on = is_array($on) ? $on : array_keys(array_filter(self::EVENTS, fn ($e) => $e[2]));

        return in_array($event, $on, true) && self::mailConfigured();
    }

    public static function mailConfigured(): bool
    {
        return filled(Setting::get('mail')['host'] ?? null);
    }

    /** Ayarlardaki SMTP'yi çalışma anında Laravel'e uygular */
    public static function applyMailConfig(): void
    {
        $m = Setting::get('mail');
        if (! $m || empty($m['host'])) {
            return;
        }
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => [
                'transport' => 'smtp',
                'scheme' => ($m['encryption'] ?? 'tls') === 'ssl' ? 'smtps' : 'smtp',
                'host' => $m['host'], 'port' => (int) ($m['port'] ?? 587),
                'username' => $m['username'] ?? null,
                'password' => ! empty($m['password']) ? Crypt::decryptString($m['password']) : null,
                'timeout' => 15,
            ],
            'mail.from' => ['address' => $m['from_address'] ?? ($m['username'] ?? 'nonepanel@'.gethostname()), 'name' => $m['from_name'] ?? 'NonePanel'],
        ]);
        app()->forgetInstance('mail.manager');
        Mail::clearResolvedInstances();
    }

    /**
     * Çevrilecek metin tanımı (karar #68): bildirim, okuyan kişinin dilinde gösterilsin diye metin değil
     * anahtar + parametreler saklanır. Parametreler de tr()/date() olabilir.
     */
    public static function tr(string $key, array $params = []): array
    {
        return ['__' => $key, 'p' => $params];
    }

    /** Tarih parametresi: okuyanın dilinde biçimlenir */
    public static function date(\DateTimeInterface $d, string $format = 'j F Y'): array
    {
        return ['@d' => $d->format('c'), 'f' => $format];
    }

    /** tr()/date()/düz metin → geçerli dilde metin */
    public static function text(mixed $v): string
    {
        if (is_array($v) && isset($v['@d'])) {
            return \Illuminate\Support\Carbon::parse($v['@d'])->timezone(config('app.timezone'))->translatedFormat($v['f'] ?? 'j F Y');
        }
        if (is_array($v) && isset($v['__'])) {
            return __($v['__'], array_map(fn ($x) => self::text($x), $v['p'] ?? []));
        }

        return (string) $v;
    }

    /** Bildirim kaydından alan (title/body): çeviri tanımı varsa okuyanın dilinde */
    public static function show(array $data, string $field): string
    {
        return isset($data[$field.'_t']) ? self::text($data[$field.'_t']) : (string) ($data[$field] ?? '');
    }

    /** Bildir: aynı anahtar daha önce bildirildiyse hiçbir şey yapmaz. Gönderildiyse true. */
    /**
     * Bildirimdeki bağlantı paneli açan adrese göre: zamanlanmış görevler route()'u APP_URL ile (ör. IP) üretir;
     * panel alan adıyla açıldıysa bağlantı da o adda kalmalı. Yalnızca yol + sorgu döner (açık yönlendirme yok).
     */
    public static function local(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }
        $u = parse_url($url);
        $path = '/'.ltrim((string) ($u['path'] ?? '/'), '/');

        return $path.(isset($u['query']) ? '?'.$u['query'] : '').(isset($u['fragment']) ? '#'.$u['fragment'] : '');
    }

    public static function raise(string $event, string $key, string|array $title, string|array $body, ?string $url = null): bool
    {
        if (DB::table('notifications')->where('dedupe_key', $key)->exists()) {
            return false;
        }
        [, $level] = self::EVENTS[$event];
        $mail = self::mailEnabled($event);
        if ($mail) {
            self::applyMailConfig();
        }
        $users = User::all();
        // Alıcı başına dil: e-posta her yöneticinin kendi dilinde üretilir (PanelAlert::toMail)
        try {
            Notification::send($users, new PanelAlert($event, $level, $title, $body, $url, $key, $mail));
        } catch (\Throwable $e) {
            // e-posta gönderilemezse panel bildirimi yine de kaydedilsin
            Log::error('bildirim e-postası gönderilemedi: '.$e->getMessage());
            if ($mail) {
                Notification::send($users, new PanelAlert($event, $level, $title, $body, $url, $key, false));
            }
        }
        DB::table('notifications')->whereNull('dedupe_key')->where('data', 'like', '%"key":'.json_encode($key).'%')->update(['dedupe_key' => $key]);
        \App\Services\Webhooks::dispatch('alert.'.$level, ['type' => $event, 'title' => self::text($title), 'body' => self::text($body), 'url' => $url]);

        return true;
    }
}
