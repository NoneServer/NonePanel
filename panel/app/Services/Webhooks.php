<?php

namespace App\Services;

use App\Models\Webhook;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Webhook teslimi (0.1.4). Her olay bir teslim kaydı olur; istek yanıttan sonra hemen denenir, olmazsa
 * webhooks:deliver komutu 1, 5, 15, 60 ve 240 dakika sonra yeniden dener.
 * İmza: X-NonePanel-Signature: t=<unix>,v1=<hex(HMAC-SHA256(gizli, "<t>.<gövde>"))>
 * Güvenlik: yalnızca HTTPS, yönlendirme izlenmez, hedef herkese açık bir IP olmalı (iç ağ ve sunucunun
 * kendisi engellenir) ve bağlantı denetlenen IP'ye sabitlenir (DNS yeniden bağlama saldırısına karşı).
 */
class Webhooks
{
    public const RETRY_MINUTES = [1, 5, 15, 60, 240];

    public const DISABLE_AFTER = 50; // art arda başarısız teslimden sonra kapat

    public static function dispatch(string $event, array $data): void
    {
        try {
            $hooks = Webhook::where('enabled', true)->get()->filter(fn ($w) => $w->wants($event));
        } catch (\Throwable) {
            return; // tablo henüz yoksa (güncelleme sırasında) sessiz geç
        }
        if ($hooks->isEmpty()) {
            return;
        }
        $ids = [];
        foreach ($hooks as $w) {
            $uuid = (string) Str::uuid();
            $body = json_encode(['id' => $uuid, 'event' => $event, 'created_at' => now()->toIso8601String(), 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $ids[] = WebhookDelivery::create(['webhook_id' => $w->id, 'uuid' => $uuid, 'event' => $event, 'payload' => $body, 'state' => 'pending', 'next_at' => now()])->id;
        }
        \Illuminate\Support\defer(function () use ($ids) {
            foreach (WebhookDelivery::with('webhook')->whereIn('id', $ids)->where('state', 'pending')->get() as $d) {
                self::deliver($d);
            }
        });
    }

    /** hedef adresi denetler; [ip, port, host] ya da hata metni */
    public static function target(string $url): array|string
    {
        $u = parse_url($url);
        if (($u['scheme'] ?? '') !== 'https' || empty($u['host']) || isset($u['user']) || isset($u['pass'])) {
            return __('Adres https:// ile başlamalı ve kullanıcı adı/parola içermemeli.');
        }
        $host = strtolower($u['host']);
        $port = (int) ($u['port'] ?? 443);
        $ips = filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) ? [trim($host, '[]')] : array_merge(
            array_column(@dns_get_record($host, DNS_A) ?: [], 'ip'), array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'));
        if (! $ips) {
            return __(':h adı çözülemedi.', ['h' => $host]);
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) || self::isOwnIp($ip)) {
                return __('Hedef iç ağda ya da bu sunucuda (:ip); webhook yalnızca internetteki bir adrese gönderilebilir.', ['ip' => $ip]);
            }
        }

        return [$ips[0], $port, $host];
    }

    private static function isOwnIp(string $ip): bool
    {
        static $own = null;
        $own ??= array_map(fn ($a) => explode('/', $a['address'])[0], rescue(fn () => app(NoneCore::class)->call('system.info', timeout: 10)['addresses'] ?? [], [], false));

        return in_array($ip, $own, true);
    }

    public static function sign(string $secret, int $t, string $body): string
    {
        return 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, $secret);
    }

    /** tek teslim denemesi; sonucu kayda ve webhook'a işler */
    public static function deliver(WebhookDelivery $d): bool
    {
        $w = $d->webhook;
        if (! $w || ! $w->enabled) {
            $d->update(['state' => 'failed', 'error' => 'webhook kapalı', 'next_at' => null]);

            return false;
        }
        $t = time();
        $status = null;
        $err = null;
        $start = microtime(true);
        $tg = self::target($w->url);
        if (is_string($tg)) {
            $err = $tg;
        } else {
            [$ip, $port, $host] = $tg;
            $ch = curl_init($w->url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => $d->payload, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_RESOLVE => [$host.':'.$port.':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip)],
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'User-Agent: NonePanel-Webhook/1', 'X-NonePanel-Event: '.$d->event,
                    'X-NonePanel-Delivery: '.$d->uuid, 'X-NonePanel-Signature: '.self::sign($w->secret, $t, $d->payload)],
            ]);
            curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE) ?: null;
            if (curl_errno($ch)) {
                $err = mb_substr(curl_error($ch), 0, 300);
            } elseif ($status < 200 || $status >= 300) {
                $err = 'HTTP '.$status;
            }
            curl_close($ch);
        }
        $ok = $err === null;
        $n = $d->attempts + 1;
        $d->update(['attempts' => $n, 'status' => $status, 'error' => $err, 'ms' => (int) round((microtime(true) - $start) * 1000),
            'state' => $ok ? 'ok' : ($n > count(self::RETRY_MINUTES) ? 'failed' : 'pending'),
            'next_at' => $ok || $n > count(self::RETRY_MINUTES) ? null : now()->addMinutes(self::RETRY_MINUTES[$n - 1])]);
        $w->forceFill(['last_at' => now(), 'last_status' => $status, 'fails' => $ok ? 0 : $w->fails + 1])->save();
        if (! $ok && $w->fails >= self::DISABLE_AFTER) {
            $w->forceFill(['enabled' => false])->save();
            Log::warning('webhook art arda başarısız olduğu için kapatıldı', ['id' => $w->id, 'name' => $w->name]);
        }

        return $ok;
    }

    /** hesabın webhook'ta paylaşılan görünümü */
    public static function accountData(\App\Models\Account $a): array
    {
        return ['username' => $a->username, 'domain' => $a->domain, 'status' => $a->status, 'suspend_reason' => $a->suspend_reason,
            'package' => $a->package ? ['id' => $a->package->id, 'name' => $a->package->name] : null, 'email' => $a->email,
            'expires_at' => $a->expires_at?->toDateString()];
    }
}
