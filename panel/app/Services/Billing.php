<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Order;
use App\Models\Package;
use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Faturalama (0.1.7): ayarlar, KDV hesabı, sipariş, ödeme sonrası hesap açma / süre uzatma.
 * Tutarlar kuruş (cent) cinsinden tam sayıdır; KDV oranı yüzde × 100 (20 = 2000).
 * Gizli anahtarlar (iyzico secret, PayTR salt/key, Stripe secret) yönetici anahtarıyla şifreli saklanır;
 * müşteri süreci ayarlar tablosunu okuyabilse de çözemez (karar #158).
 */
class Billing
{
    public const SECRETS = ['iyzico.secret_key', 'paytr.merchant_key', 'paytr.merchant_salt', 'stripe.secret_key', 'stripe.webhook_secret'];

    public const DEFAULTS = [
        'enabled' => false, 'currency' => 'TRY', 'vat_rate' => 2000, 'price_mode' => 'excl', 'order_prefix' => 'NP',
        'company' => ['name' => '', 'address' => '', 'tax_office' => '', 'tax_no' => '', 'phone' => '', 'email' => '', 'mersis' => ''],
        'bank' => ['enabled' => false, 'holder' => '', 'bank' => '', 'iban' => '', 'note' => ''],
        'iyzico' => ['enabled' => false, 'sandbox' => true, 'api_key' => '', 'secret_key' => ''],
        'paytr' => ['enabled' => false, 'test' => true, 'merchant_id' => '', 'merchant_key' => '', 'merchant_salt' => ''],
        'stripe' => ['enabled' => false, 'secret_key' => '', 'webhook_secret' => ''],
        'terms' => ['tr' => ['distance' => '', 'preinfo' => '', 'privacy' => ''], 'en' => ['distance' => '', 'preinfo' => '', 'privacy' => '']],
    ];

    /** Ayarlar; gizli alanlar çözülmüş (yalnızca yönetici sürecinde) */
    public static function settings(): array
    {
        $s = array_replace_recursive(self::DEFAULTS, (array) Setting::get('billing', []));
        if (! \App\Support\Panel::isCustomerPool()) {
            foreach (self::SECRETS as $k) {
                $v = data_get($s, $k);
                if (is_string($v) && $v !== '') {
                    try {
                        data_set($s, $k, Crypt::decryptString($v));
                    } catch (\Throwable) {
                        data_set($s, $k, '');
                    }
                }
            }
        }

        return $s;
    }

    /** Ayarları kaydeder; gizli alan boş gönderilirse eskisi korunur */
    public static function save(array $s): void
    {
        $old = (array) Setting::get('billing', []);
        foreach (self::SECRETS as $k) {
            $v = (string) data_get($s, $k, '');
            data_set($s, $k, $v === '' ? (string) data_get($old, $k, '') : Crypt::encryptString($v));
        }
        Setting::put('billing', array_replace_recursive(self::DEFAULTS, $s));
    }

    public static function enabled(): bool
    {
        return (bool) self::settings()['enabled'];
    }

    /** Açık ve anahtarları girilmiş ödeme yöntemleri */
    public static function methods(): array
    {
        $s = self::settings();
        $m = [];
        if ($s['iyzico']['enabled'] && $s['iyzico']['api_key'] !== '' && $s['iyzico']['secret_key'] !== '') {
            $m[] = 'iyzico';
        }
        if ($s['paytr']['enabled'] && $s['paytr']['merchant_id'] !== '' && $s['paytr']['merchant_key'] !== '' && $s['paytr']['merchant_salt'] !== '') {
            $m[] = 'paytr';
        }
        if ($s['stripe']['enabled'] && $s['stripe']['secret_key'] !== '') {
            $m[] = 'stripe';
        }
        if ($s['bank']['enabled'] && $s['bank']['iban'] !== '') {
            $m[] = 'bank';
        }

        return $m;
    }

    /** Satıştaki paketler */
    public static function packages()
    {
        return Package::shared()->where('for_sale', true)->where(fn ($q) => $q->whereNotNull('price_monthly')->orWhereNotNull('price_yearly'))->orderBy('id')->get();
    }

    /**
     * Fiyat → net, KDV, toplam (kuruş). price_mode "excl": girilen fiyat KDV hariç, KDV üstüne eklenir;
     * "incl": girilen fiyat KDV dahil, net ve KDV ondan ayrılır.
     */
    public static function quote(int $price, ?array $s = null): array
    {
        $s ??= self::settings();
        $rate = max(0, min(10000, (int) $s['vat_rate']));
        if ($s['price_mode'] === 'incl') {
            $total = $price;
            $net = intdiv($total * 10000 + intdiv(10000 + $rate, 2), 10000 + $rate);
            $vat = $total - $net;
        } else {
            $net = $price;
            $vat = intdiv($net * $rate + 5000, 10000);
            $total = $net + $vat;
        }

        return ['net' => $net, 'vat' => $vat, 'total' => $total, 'vat_rate' => $rate, 'currency' => $s['currency']];
    }

    public static function price(Package $p, string $period): ?int
    {
        return $period === 'yearly' ? $p->price_yearly : ($period === 'monthly' ? $p->price_monthly : null);
    }

    /** 123456 → "1.234,56" (TR) / "1,234.56" (EN) */
    public static function money(int $minor, ?string $currency = null): string
    {
        $cur = $currency ?? self::settings()['currency'];
        $en = app()->getLocale() === 'en';
        $n = number_format($minor / 100, 2, $en ? '.' : ',', $en ? ',' : '.');
        $sym = ['TRY' => '₺', 'USD' => '$', 'EUR' => '€', 'GBP' => '£'][$cur] ?? $cur;

        return $en ? $sym.$n : $n.' '.$sym;
    }

    /** "12,50" / "12.50" / "1.234,50" → 1250 kuruş; geçersizse null */
    public static function parseMoney(?string $v): ?int
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        $v = str_replace([' ', '₺'], '', $v);
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $v) || preg_match('/^\d+,\d{1,2}$/', $v)) {
            $v = str_replace(['.', ','], ['', '.'], $v);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $v)) {
            $v = str_replace(',', '', $v);
        }
        if (! preg_match('/^\d{1,9}(\.\d{1,2})?$/', $v)) {
            return null;
        }
        [$i, $f] = array_pad(explode('.', $v), 2, '0');

        return (int) $i * 100 + (int) str_pad(substr($f, 0, 2), 2, '0');
    }

    /** Yeni sipariş (ödeme bekliyor). $c: müşteri bilgileri; tutar her zaman sunucuda hesaplanır */
    public static function createOrder(string $kind, Package $p, string $period, array $c, ?string $domain, ?Account $a, string $ip, string $source): Order
    {
        $price = self::price($p, $period);
        if ($price === null || ! $p->for_sale) {
            throw new \InvalidArgumentException(__('Bu paket bu dönem için satışta değil.'));
        }
        $s = self::settings();
        $q = self::quote($price, $s);

        $o = DB::transaction(function () use ($kind, $p, $period, $c, $domain, $a, $ip, $source, $q, $s) {
            $o = Order::create(['number' => 'tmp-'.Str::random(16), 'token' => Str::random(48), 'kind' => $kind, 'account_id' => $a?->id, 'package_id' => $p->id,
                'package_name' => $p->name, 'period' => $period, 'domain' => $domain, 'customer' => $c, 'net' => $q['net'], 'vat_rate' => $q['vat_rate'],
                'vat' => $q['vat'], 'total' => $q['total'], 'currency' => $q['currency'], 'status' => 'pending', 'ip' => $ip, 'terms_accepted_at' => now(), 'source' => $source]);
            $prefix = preg_match('/^[A-Z]{1,6}$/', (string) $s['order_prefix']) ? $s['order_prefix'] : 'NP';
            $o->update(['number' => sprintf('%s-%s-%06d', $prefix, now()->format('Y'), $o->id)]);

            return $o;
        });
        // yöneticiye haber (0.1.8): yönetici kendi oluşturduğu ödeme bağlantısı için bildirim almaz
        if ($source !== 'admin') {
            Alerts::raise('order_created', 'order-new:'.$o->number, Alerts::tr('Yeni sipariş: :n (:t)', ['n' => $o->number, 't' => self::money($o->total, $o->currency)]),
                Alerts::tr(':k · :p · :d', ['k' => $kind === 'renew' ? 'yenileme' : 'yeni hesap', 'p' => $p->name, 'd' => (string) ($domain ?? '')]), '/faturalama/siparisler?durum=pending');
        }

        return $o;
    }

    /** Siparişe uyarı notu ekler (hata değildir; sipariş durumu değişmez). Ör. e-posta gönderilemedi. */
    public static function note(Order $o, ?string $msg): void
    {
        if ($msg === null || $msg === '') {
            return;
        }
        $cur = (string) $o->fresh()?->notice;
        if (str_contains($cur, $msg)) {
            return;
        }
        $o->forceFill(['notice' => mb_substr(trim($cur.($cur !== '' ? ' · ' : '').$msg), 0, 500)])->save();
    }

    /** Siparişler menüsündeki sayaç: ödeme bekleyen ve ödenip tamamlanamayan siparişler */
    public static function attentionCount(): int
    {
        if (! self::enabled()) {
            return 0;
        }

        return Order::whereIn('status', ['pending', 'paid'])->count();
    }

    /**
     * Ödeme doğrulandı: sipariş bir kez "paid" olur (aynı bildirim iki kez gelse de), sonra hesap açılır ya da süre uzar.
     * $amount: sağlayıcının bildirdiği tutar (kuruş); siparişle tutmazsa işlem yapılmaz.
     */
    public static function markPaid(Order $o, string $method, string $ref, ?int $amount, ?string $currency): bool
    {
        if ($amount !== null && $amount !== $o->total) {
            Log::warning('ödeme tutarı siparişle tutmuyor', ['order' => $o->number, 'expected' => $o->total, 'got' => $amount]);
            $o->update(['error' => mb_substr(__('Ödenen tutar siparişle tutmuyor (:a ≠ :b).', ['a' => $amount, 'b' => $o->total]), 0, 500)]);

            return false;
        }
        if ($currency !== null && strtoupper($currency) !== $o->currency) {
            $o->update(['error' => __('Para birimi siparişle tutmuyor.')]);

            return false;
        }
        // yalnızca bekleyen sipariş ödenir; eşzamanlı iki bildirimden yalnızca biri geçer
        $n = Order::whereKey($o->id)->whereIn('status', ['pending', 'failed'])->update(['status' => 'paid', 'method' => $method, 'provider_ref' => mb_substr($ref, 0, 120), 'paid_at' => now(), 'error' => null]);
        if ($n !== 1) {
            return $o->fresh()->status !== 'pending';
        }
        Log::info('sipariş ödendi', ['order' => $o->number, 'method' => $method, 'ref' => $ref]);
        self::fulfil($o->fresh());

        return true;
    }

    /** Ödenmiş siparişi tamamlar: yeni hesap ya da süre uzatma. Hata olursa sipariş "paid" kalır, yönetici yeniden dener. */
    public static function fulfil(Order $o): void
    {
        if ($o->status !== 'paid') {
            return;
        }
        // Ödeme doğrulandıktan sonra çalışır; müşteri portunun ön kapısında da tam yetkili istemci gerekir
        // (ön kapıda app(NoneCore) bilerek kısıtlıdır). Müşteri sürecinde hiç çalışmaz.
        abort_if(\App\Support\Panel::isCustomerPool(), 500);
        $core = new NoneCore;
        try {
            if ($o->kind === 'renew') {
                $a = $o->account ?? throw new \RuntimeException(__('Hesap bulunamadı.'));
                $base = $a->expires_at && $a->expires_at->isFuture() ? $a->expires_at->copy() : now();
                $new = $o->period === 'yearly' ? $base->addYearNoOverflow() : $base->addMonthNoOverflow();
                $a->update(['expires_at' => $new->toDateString(), 'billing_cycle' => $o->period]);
                if ($a->status === 'suspended' && $a->expired_suspended && ! $a->delete_at) {
                    $core->call('account.unsuspend', ['username' => $a->username], timeout: 120);
                    $a->update(['status' => 'active', 'suspend_reason' => null, 'expired_suspended' => false]);
                }
            } else {
                $c = $o->customer;
                $p = Provisioner::create(['domain' => $o->domain, 'package' => $o->package ?? $o->package_name, 'email' => $c['email'] ?? null,
                    'notify' => 'activation', 'billing_cycle' => $o->period], $core);
                $o->account_id = $p['account']->id;
                if ($p['warnings']) {
                    $o->notice = mb_substr(implode(' · ', $p['warnings']), 0, 500); // hesap açıldı; uyarı hata değildir
                }
                $o->error = null;
            }
            $o->status = 'completed';
            $o->completed_at = now();
            $o->save();
        } catch (\Throwable $e) {
            $msg = $e instanceof ProvisionException || $e instanceof NoneCoreException ? $e->getMessage() : __('Beklenmeyen hata');
            Log::error('ödenen sipariş tamamlanamadı', ['order' => $o->number, 'error' => $e->getMessage()]);
            $o->update(['error' => mb_substr($msg, 0, 500)]);
            Alerts::raise('order_failed', 'order-failed:'.$o->number, Alerts::tr(':n ödendi ama tamamlanamadı', ['n' => $o->number]),
                Alerts::tr('Hata: :e. Faturalama → Siparişler sayfasından yeniden dene.', ['e' => $msg]), '/faturalama/siparisler?durum=paid');

            return;
        }
        self::note($o, BillingMail::paymentReceived($o->fresh()));
        Alerts::raise('order_paid', 'order-paid:'.$o->number, Alerts::tr('Yeni ödeme: :n (:t)', ['n' => $o->number, 't' => self::money($o->total, $o->currency)]),
            Alerts::tr(':k · :p · :d', ['k' => $o->kind === 'renew' ? 'yenileme' : 'yeni hesap', 'p' => $o->package_name, 'd' => $o->domain ?? $o->account?->domain ?? '']), '/faturalama/siparisler');
    }

    /** Müşterinin sipariş sayfası (tahmin edilemez belirteçle; giriş gerekmez) */
    public static function orderUrl(Order $o): string
    {
        return \App\Support\Panel::userPublicUrl('/satin-al/siparis/'.$o->token);
    }
}
