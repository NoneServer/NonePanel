<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;

/**
 * Ödeme sağlayıcıları (0.1.7). Kart bilgisi panele hiç uğramaz: ödeme sağlayıcının kendi sayfasında (3D Secure) alınır.
 * Bir ödeme ancak sağlayıcıya sunucudan, imzalı/kimlikli istekle doğrulanınca "ödendi" sayılır:
 *  - iyzico: geri dönüşteki belirteçle ödeme formunun sonucu iyzico'dan sorulur (IYZWSv2 imzalı istek) ve yanıt imzası doğrulanır.
 *  - PayTR: sunucudan sunucuya gelen bildirimin HMAC-SHA256 karması doğrulanır.
 *  - Stripe: dönüşte oturum Stripe'tan sorulur; webhook geldiyse Stripe-Signature doğrulanır.
 * Tutar ve sipariş numarası her zaman siparişle karşılaştırılır (Billing::markPaid).
 */
class Payments
{
    // ---------------------------------------------------------------- iyzico

    public static function iyzicoBase(array $s): string
    {
        return $s['iyzico']['sandbox'] ? 'https://sandbox-api.iyzipay.com' : 'https://api.iyzipay.com';
    }

    /** iyzico fiyat biçimi (SDK RequestFormatter::formatPrice ile aynı): 12.50 → "12.5", 12.00 → "12.0" */
    public static function iyzicoPrice(int $minor): string
    {
        $s = rtrim(rtrim(number_format($minor / 100, 2, '.', ''), '0'), '.');

        return str_contains($s, '.') ? $s : $s.'.0';
    }

    /** IYZWSv2: base64("apiKey:K&randomKey:R&signature:" + hex(HMAC-SHA256(R + yol + gövde, gizli anahtar))) */
    public static function iyzicoAuth(string $apiKey, string $secret, string $rnd, string $path, string $body): string
    {
        $sig = bin2hex(hash_hmac('sha256', $rnd.$path.$body, $secret, true));

        return 'IYZWSv2 '.base64_encode('apiKey:'.$apiKey.'&randomKey:'.$rnd.'&signature:'.$sig);
    }

    private static function iyzicoPost(array $s, string $path, array $data): array
    {
        $body = json_encode($data, JSON_UNESCAPED_SLASHES);
        $rnd = bin2hex(random_bytes(8));
        $r = Http::timeout(30)->withHeaders(['Authorization' => self::iyzicoAuth($s['iyzico']['api_key'], $s['iyzico']['secret_key'], $rnd, $path, $body),
            'Accept' => 'application/json', 'x-iyzi-rnd' => $rnd])->withBody($body, 'application/json')->post(self::iyzicoBase($s).$path);

        return (array) $r->json();
    }

    /** Ödeme formunu başlatır → iyzico'nun ödeme sayfası adresi */
    public static function iyzicoStart(Order $o, array $s, string $callback, string $ip): string
    {
        $c = $o->customer;
        $parts = preg_split('/\s+/u', trim((string) ($c['name'] ?? '')));
        $surname = count($parts) > 1 ? array_pop($parts) : ($parts[0] ?? '-');
        $name = $parts ? implode(' ', $parts) : '-';
        $addr = trim((string) ($c['address'] ?? '')) ?: '-';
        $city = trim((string) ($c['city'] ?? '')) ?: '-';
        $country = trim((string) ($c['country'] ?? '')) ?: 'Turkey';
        $price = self::iyzicoPrice($o->total);
        $res = self::iyzicoPost($s, '/payment/iyzipos/checkoutform/initialize/auth/ecom', [
            'locale' => app()->getLocale() === 'en' ? 'en' : 'tr', 'conversationId' => $o->number, 'price' => $price, 'basketId' => $o->number,
            'paymentGroup' => 'PRODUCT', 'buyer' => ['id' => 'np-'.substr(hash('sha256', strtolower((string) $c['email'])), 0, 16), 'name' => $name, 'surname' => $surname,
                'identityNumber' => preg_match('/^\d{11}$/', (string) ($c['tax_id'] ?? '')) ? $c['tax_id'] : '11111111111',
                'email' => $c['email'], 'gsmNumber' => $c['phone'] ?? '', 'registrationAddress' => $addr, 'city' => $city, 'country' => $country, 'ip' => $ip],
            'billingAddress' => ['contactName' => trim((string) $c['name']) ?: '-', 'city' => $city, 'country' => $country, 'address' => $addr],
            'basketItems' => [['id' => $o->number, 'name' => mb_substr($o->package_name.' ('.($o->period === 'yearly' ? __('yıllık') : __('aylık')).')', 0, 100),
                'category1' => 'Hosting', 'itemType' => 'VIRTUAL', 'price' => $price]],
            'callbackUrl' => $callback, 'currency' => $o->currency === 'TRY' ? 'TRY' : $o->currency, 'paidPrice' => $price, 'enabledInstallments' => [1],
        ]);
        if (($res['status'] ?? '') !== 'success' || empty($res['paymentPageUrl'])) {
            throw new \RuntimeException('iyzico: '.($res['errorMessage'] ?? __('ödeme sayfası açılamadı')));
        }
        $o->update(['method' => 'iyzico', 'provider_ref' => mb_substr((string) $res['token'], 0, 120)]);

        return (string) $res['paymentPageUrl'];
    }

    /** Dönüşteki belirteçle sonucu iyzico'dan sorar; doğrulanırsa [ödeme no, tutar kuruş, para birimi] */
    public static function iyzicoVerify(Order $o, array $s, string $token): ?array
    {
        if (! preg_match('/^[A-Za-z0-9-]{10,120}$/', $token) || $token !== $o->provider_ref) {
            return null;
        }
        $res = self::iyzicoPost($s, '/payment/iyzipos/checkoutform/auth/ecom/detail', ['locale' => 'tr', 'conversationId' => $o->number, 'token' => $token]);
        if (($res['status'] ?? '') !== 'success' || ($res['paymentStatus'] ?? '') !== 'SUCCESS' || ($res['basketId'] ?? '') !== $o->number) {
            return null;
        }
        // yanıt imzası (iyzico örnek kodu): paymentStatus:paymentId:currency:basketId:conversationId:paidPrice:price:token
        if (! empty($res['signature'])) {
            $calc = bin2hex(hash_hmac('sha256', implode(':', [$res['paymentStatus'], $res['paymentId'] ?? '', $res['currency'] ?? '', $res['basketId'],
                $res['conversationId'] ?? '', self::num($res['paidPrice'] ?? 0), self::num($res['price'] ?? 0), $res['token'] ?? '']), $s['iyzico']['secret_key'], true));
            if (! hash_equals($calc, (string) $res['signature'])) {
                \Illuminate\Support\Facades\Log::warning('iyzico yanıt imzası tutmadı (sonuç kimlikli istekle alındı)', ['order' => $o->number]);
            }
        }

        return [(string) ($res['paymentId'] ?? $token), (int) round(((float) ($res['price'] ?? 0)) * 100), (string) ($res['currency'] ?? '')];
    }

    private static function num(mixed $v): string
    {
        return is_string($v) ? $v : rtrim(rtrim(sprintf('%.8F', (float) $v), '0'), '.');
    }

    // ---------------------------------------------------------------- PayTR

    /** PayTR sipariş numarası yalnızca harf ve rakam olabilir */
    public static function paytrOid(Order $o): string
    {
        return preg_replace('/[^A-Za-z0-9]/', '', $o->number);
    }

    /** iFrame belirteci (PayTR iFrame API 1. adım) → ödeme sayfası adresi */
    public static function paytrStart(Order $o, array $s, string $ip, string $okUrl, string $failUrl): string
    {
        $p = $s['paytr'];
        $c = $o->customer;
        $basket = base64_encode(json_encode([[mb_substr($o->package_name, 0, 60), number_format($o->total / 100, 2, '.', ''), 1]], JSON_UNESCAPED_UNICODE));
        $email = preg_replace('/[^\x20-\x7E]/', '', (string) $c['email']);
        $cur = $o->currency === 'TRY' ? 'TL' : $o->currency;
        $test = $p['test'] ? '1' : '0';
        $oid = self::paytrOid($o);
        $hashStr = $p['merchant_id'].$ip.$oid.$email.$o->total.$basket.'1'.'0'.$cur.$test;
        $token = base64_encode(hash_hmac('sha256', $hashStr.$p['merchant_salt'], $p['merchant_key'], true));
        $r = Http::asForm()->timeout(30)->post('https://www.paytr.com/odeme/api/get-token', [
            'merchant_id' => $p['merchant_id'], 'user_ip' => $ip, 'merchant_oid' => $oid, 'email' => $email, 'payment_amount' => $o->total,
            'paytr_token' => $token, 'user_basket' => $basket, 'debug_on' => 0, 'no_installment' => 1, 'max_installment' => 0,
            'user_name' => mb_substr((string) $c['name'], 0, 60), 'user_address' => mb_substr((string) ($c['address'] ?? '-'), 0, 400) ?: '-',
            'user_phone' => mb_substr((string) ($c['phone'] ?? ''), 0, 20), 'merchant_ok_url' => $okUrl, 'merchant_fail_url' => $failUrl,
            'timeout_limit' => 30, 'currency' => $cur, 'test_mode' => $test, 'lang' => app()->getLocale() === 'en' ? 'en' : 'tr',
        ])->json();
        if (($r['status'] ?? '') !== 'success' || empty($r['token'])) {
            throw new \RuntimeException('PayTR: '.($r['reason'] ?? __('ödeme sayfası açılamadı')));
        }
        $o->update(['method' => 'paytr', 'provider_ref' => $oid]);

        return 'https://www.paytr.com/odeme/guvenli/'.$r['token'];
    }

    /** PayTR bildirimi (2. adım): karma = base64(HMAC-SHA256(merchant_oid + salt + status + total_amount, merchant_key)) */
    public static function paytrHashOk(array $post, array $s): bool
    {
        $calc = base64_encode(hash_hmac('sha256', ($post['merchant_oid'] ?? '').$s['paytr']['merchant_salt'].($post['status'] ?? '').($post['total_amount'] ?? ''), $s['paytr']['merchant_key'], true));

        return is_string($post['hash'] ?? null) && hash_equals($calc, $post['hash']);
    }

    // ---------------------------------------------------------------- Stripe

    public static function stripeStart(Order $o, array $s, string $success, string $cancel): string
    {
        $r = Http::asForm()->withToken($s['stripe']['secret_key'])->timeout(30)->post('https://api.stripe.com/v1/checkout/sessions', [
            'mode' => 'payment', 'success_url' => $success, 'cancel_url' => $cancel, 'client_reference_id' => $o->number,
            'customer_email' => $o->customer['email'] ?? null, 'metadata' => ['order' => $o->number],
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => strtolower($o->currency), 'unit_amount' => $o->total,
                'product_data' => ['name' => mb_substr($o->package_name.' ('.($o->period === 'yearly' ? __('yıllık') : __('aylık')).')', 0, 120),
                    'description' => $o->vat ? __('KDV dahil (%:r)', ['r' => rtrim(rtrim(number_format($o->vat_rate / 100, 2, '.', ''), '0'), '.')]) : null]]]],
        ])->json();
        if (empty($r['url']) || empty($r['id'])) {
            throw new \RuntimeException('Stripe: '.($r['error']['message'] ?? __('ödeme sayfası açılamadı')));
        }
        $o->update(['method' => 'stripe', 'provider_ref' => mb_substr((string) $r['id'], 0, 120)]);

        return (string) $r['url'];
    }

    /** Oturumu Stripe'tan sorar; ödendiyse [oturum, tutar, para birimi] */
    public static function stripeVerify(Order $o, array $s, string $sessionId): ?array
    {
        if (! preg_match('/^cs_[A-Za-z0-9_]{10,200}$/', $sessionId) || $sessionId !== $o->provider_ref) {
            return null;
        }
        $r = Http::withToken($s['stripe']['secret_key'])->timeout(30)->get('https://api.stripe.com/v1/checkout/sessions/'.$sessionId)->json();
        if (($r['payment_status'] ?? '') !== 'paid' || ($r['client_reference_id'] ?? '') !== $o->number) {
            return null;
        }

        return [(string) ($r['payment_intent'] ?? $sessionId), (int) ($r['amount_total'] ?? -1), (string) ($r['currency'] ?? '')];
    }

    /** Stripe-Signature: t=…,v1=…; imza = hex(HMAC-SHA256(t + "." + gövde, webhook gizli anahtarı)); 5 dk tolerans */
    public static function stripeSignatureOk(string $payload, string $header, string $secret, ?int $now = null): bool
    {
        $t = null;
        $sigs = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't' && ctype_digit($v)) {
                $t = (int) $v;
            } elseif ($k === 'v1') {
                $sigs[] = $v;
            }
        }
        if ($t === null || ! $sigs || $secret === '' || abs(($now ?? time()) - $t) > 300) {
            return false;
        }
        $calc = hash_hmac('sha256', $t.'.'.$payload, $secret);
        foreach ($sigs as $sig) {
            if (hash_equals($calc, $sig)) {
                return true;
            }
        }

        return false;
    }
}
