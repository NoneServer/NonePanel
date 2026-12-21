<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\VendorTicket;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * NonePanel ürün desteği istemcisi (karar #145). Bu kurulumun yöneticisi NonePanel sahibine (noneserver.com)
 * yazar; yanıtlar burada görünür. Her talebe sistem bilgisi eklenir: sürüm, işletim sistemi, çekirdek, kaynaklar,
 * kurulu bileşenler ve PHP sürümleri. Alan adı, sunucu adı, IP, parola ve müşteri bilgisi gönderilmez.
 *
 * API (JSON, HTTPS): POST {base}/tickets · GET {base}/tickets/{id}?token= · POST {base}/tickets/{id}/messages ·
 * POST {base}/tickets/{id}/close. Taban adres NP_VENDOR_URL ile değiştirilebilir (test için).
 */
class VendorSupport
{
    public const CATEGORIES = ['bug' => 'Hata bildirimi', 'question' => 'Soru', 'feature' => 'Öneri', 'other' => 'Diğer'];

    public static function base(): string
    {
        return rtrim((string) config('nonepanel.vendor_url'), '/');
    }

    /** kurulumun kalıcı, anonim kimliği (talepleri tek kurulumda toplamak için) */
    public static function installId(): string
    {
        $id = Setting::get('vendor.install_id');
        if (! is_string($id) || ! preg_match('/^[0-9a-f-]{36}$/', $id)) {
            $id = (string) Str::uuid();
            Setting::put('vendor.install_id', $id);
        }

        return $id;
    }

    /** gönderilecek sistem bilgisi (önizlemede de bu gösterilir) */
    public static function systemInfo(NoneCore $core): array
    {
        $si = rescue(fn () => $core->call('system.info', timeout: 15), [], false);
        $comps = rescue(fn () => collect($core->call('component.list', timeout: 20)['components'] ?? [])->where('installed', true)->pluck('key')->values()->all(), [], false);
        $php = rescue(fn () => collect($core->call('php.list', timeout: 20)['versions'] ?? [])->pluck('version')->values()->all(), [], false);

        return array_filter([
            'nonepanel' => $si['nonecore_version'] ?? null,
            'os' => $si['os'] ?? null,
            'kernel' => $si['kernel'] ?? null,
            'cpu_level' => $si['cpu_level'] ?? null,
            'cpu_cores' => $si['resources']['cpu_cores'] ?? null,
            'ram_mb' => $si['resources']['ram_mb'] ?? null,
            'components' => $comps,
            'php' => $php,
            'panel_lang' => app()->getLocale(),
        ], fn ($v) => $v !== null && $v !== []);
    }

    private static function http()
    {
        return Http::acceptJson()->asJson()->timeout(20)->withUserAgent('NonePanel-Support/1');
    }

    private static function check($r): array
    {
        if ($r->failed()) {
            $msg = $r->json('error') ?: ($r->status() === 429 ? __('Çok sık gönderim; biraz sonra yeniden dene.') : __('NonePanel destek sunucusu yanıt vermedi (HTTP :c).', ['c' => $r->status()]));
            throw new RuntimeException($msg);
        }

        return (array) $r->json();
    }

    public static function open(NoneCore $core, string $subject, string $category, string $message, string $email, string $name, ?int $userId): VendorTicket
    {
        try {
            $r = self::check(self::http()->post(self::base().'/tickets', [
                'install_id' => self::installId(), 'subject' => $subject, 'category' => $category, 'message' => $message,
                'email' => $email, 'name' => $name, 'lang' => app()->getLocale(), 'system' => self::systemInfo($core),
            ]));
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw new RuntimeException(__('NonePanel destek sunucusuna bağlanılamadı. Sunucunun internete çıkışını kontrol et.'));
        }
        if (empty($r['id']) || empty($r['token'])) {
            throw new RuntimeException(__('NonePanel destek sunucusundan geçersiz yanıt.'));
        }
        $t = VendorTicket::create(['remote_id' => (string) $r['id'], 'token' => (string) $r['token'], 'subject' => $subject, 'category' => $category,
            'status' => 'open', 'messages' => [['from' => 'user', 'body' => $message, 'at' => now()->toIso8601String()]], 'created_by' => $userId, 'synced_at' => now()]);

        return $t;
    }

    /** uzak yazışmayı çeker; yeni destek yanıtı geldiyse true */
    public static function sync(VendorTicket $t): bool
    {
        try {
            $r = self::check(self::http()->get(self::base().'/tickets/'.rawurlencode($t->remote_id), ['token' => $t->token]));
        } catch (\Throwable $e) {
            throw new RuntimeException($e instanceof RuntimeException ? $e->getMessage() : __('NonePanel destek sunucusuna bağlanılamadı.'));
        }
        $msgs = collect($r['messages'] ?? [])->map(fn ($m) => ['from' => ($m['from'] ?? '') === 'support' ? 'support' : 'user', 'body' => mb_substr((string) ($m['body'] ?? ''), 0, 20000), 'at' => (string) ($m['at'] ?? '')])->values()->all();
        $before = collect($t->messages ?? [])->where('from', 'support')->count();
        $after = collect($msgs)->where('from', 'support')->count();
        $status = in_array($r['status'] ?? '', ['open', 'answered', 'closed'], true) ? $r['status'] : $t->status;
        $t->fill(['messages' => $msgs ?: $t->messages, 'status' => $status, 'synced_at' => now()]);
        if ($after > $before) {
            $t->unread = true;
        }
        $t->save();

        return $after > $before;
    }

    public static function reply(VendorTicket $t, string $message): void
    {
        self::check(self::http()->post(self::base().'/tickets/'.rawurlencode($t->remote_id).'/messages', ['token' => $t->token, 'message' => $message]));
        $m = $t->messages ?? [];
        $m[] = ['from' => 'user', 'body' => $message, 'at' => now()->toIso8601String()];
        $t->update(['messages' => $m, 'status' => 'open']);
    }

    public static function close(VendorTicket $t): void
    {
        self::check(self::http()->post(self::base().'/tickets/'.rawurlencode($t->remote_id).'/close', ['token' => $t->token]));
        $t->update(['status' => 'closed']);
    }
}
