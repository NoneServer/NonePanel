<?php

namespace App\Http\Controllers\Customer;

use App\Models\Account;
use App\Models\Order;
use App\Models\Package;
use App\Services\Billing;
use App\Services\Payments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Herkese açık sipariş sayfası ve ödeme dönüşleri (0.1.7). Müşteri portunun "ön kapısı"nda, yönetici sürecinde çalışır.
 * Tutar her zaman sunucuda hesaplanır; ödeme ancak sağlayıcıya sunucudan doğrulatılınca işlenir (Payments, Billing::markPaid).
 */
class ShopController
{
    private function guard(): void
    {
        abort_unless(Billing::enabled(), 404);
    }

    /** Sipariş sayfaları belirteç taşır: adres başka siteye "Referer" olarak gitmesin */
    private function noStore($resp, bool $secret = true)
    {
        return $resp->header('Cache-Control', 'no-store')->header('Referrer-Policy', $secret ? 'no-referrer' : 'same-origin');
    }

    public function index(Request $r)
    {
        $this->guard();

        return $this->noStore(response()->view('shop.index', ['packages' => Billing::packages(), 's' => Billing::settings()]), false);
    }

    public function form(Request $r)
    {
        $this->guard();
        $p = Billing::packages()->firstWhere('id', (int) $r->query('paket'));
        $period = $r->query('donem') === 'yearly' ? 'yearly' : 'monthly';
        abort_unless($p && Billing::price($p, $period) !== null, 404);

        return $this->noStore(response()->view('shop.form', ['p' => $p, 'period' => $period, 's' => Billing::settings(),
            'q' => Billing::quote(Billing::price($p, $period)), 'methods' => Billing::methods()]), false);
    }

    public function store(Request $r)
    {
        $this->guard();
        $methods = Billing::methods();
        $r->merge(['domain' => rtrim(strtolower(trim(preg_replace('#^(https?://)?(www\.)?#i', '', (string) $r->input('domain')))), '/.')]);
        $formUrl = route('u.shop.form', ['paket' => (int) $r->input('package'), 'donem' => $r->input('period') === 'yearly' ? 'yearly' : 'monthly']);
        $v = \Illuminate\Support\Facades\Validator::make($r->all(), [
            'package' => ['required', 'integer'],
            'period' => ['required', 'in:monthly,yearly'],
            'domain' => ['required', 'max:253', 'regex:/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+(xn--[a-z0-9-]{1,59}|[a-z]{2,63})$/', 'unique:accounts,domain'],
            'name' => ['required', 'string', 'max:120'],
            'company' => ['nullable', 'string', 'max:160'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['required', 'regex:/^\+?[0-9 ()-]{7,20}$/'],
            'address' => ['required', 'string', 'max:300'],
            'city' => ['required', 'string', 'max:60'],
            'country' => ['required', 'string', 'max:60'],
            'tax_id' => ['nullable', 'regex:/^\d{10,11}$/'],
            'tax_office' => ['nullable', 'string', 'max:80'],
            'method' => ['required', 'in:'.implode(',', $methods ?: ['none'])],
            'accept' => ['accepted'],
        ], ['accept.accepted' => __('Devam etmek için sözleşmeleri onaylaman gerekiyor.'), 'domain.unique' => __('Bu alan adı bu sunucuda zaten kullanılıyor.')],
            ['domain' => __('alan adı'), 'name' => __('ad soyad'), 'email' => __('e-posta'), 'phone' => __('telefon'), 'address' => __('adres'),
                'city' => __('şehir'), 'country' => __('ülke'), 'tax_id' => __('TC kimlik / vergi no'), 'method' => __('ödeme yöntemi')]);
        if ($v->fails()) {
            return redirect($formUrl)->withInput()->withErrors($v);
        }
        $in = $v->validated();
        $p = Billing::packages()->firstWhere('id', (int) $in['package']);
        abort_unless($p && Billing::price($p, $in['period']) !== null, 422);
        if (Order::where('domain', $in['domain'])->whereIn('status', ['pending', 'paid'])->where('created_at', '>', now()->subHours(2))->exists()) {
            return redirect($formUrl)->withInput()->withErrors(['domain' => __('Bu alan adı için az önce açılmış bir sipariş var. E-postandaki sipariş bağlantısından devam et.')]);
        }
        $c = collect($in)->only(['name', 'company', 'email', 'phone', 'address', 'city', 'country', 'tax_id', 'tax_office'])->map(fn ($v) => is_string($v) ? trim($v) : $v)->all();
        $o = Billing::createOrder('new', $p, $in['period'], $c, $in['domain'], null, (string) $r->ip(), 'shop');
        $o->update(['method' => $in['method']]);
        Log::info('yeni sipariş', ['order' => $o->number, 'domain' => $o->domain, 'ip' => $r->ip()]);
        \App\Services\BillingMail::orderCreated($o);

        return redirect(Billing::orderUrl($o));
    }

    private function find(string $token): Order
    {
        $o = preg_match('/^[A-Za-z0-9]{48}$/', $token) ? Order::where('token', $token)->first() : null;
        abort_unless($o, 404);

        return $o;
    }

    public function order(string $token)
    {
        $o = $this->find($token);

        return $this->noStore(response()->view('shop.order', ['o' => $o, 's' => Billing::settings(), 'methods' => Billing::methods(),
            'conn' => $o->status === 'completed' && $o->account ? \App\Services\Provisioner::connection($o->account) : null]));
    }

    /** Ödemeyi başlat (bağlantıyla: CSP form-action yönlendirmeyi engellemesin) */
    public function pay(Request $r, string $token, string $method)
    {
        $o = $this->find($token);
        $this->guard();
        abort_unless(in_array($method, Billing::methods(), true) && $o->isOpen(), 404);
        $s = Billing::settings();
        try {
            return match ($method) {
                'iyzico' => redirect()->away(Payments::iyzicoStart($o, $s, route('u.pay.iyzico', $o->token), (string) $r->ip())),
                'stripe' => redirect()->away(Payments::stripeStart($o, $s, route('u.pay.stripe', $o->token).'?session_id={CHECKOUT_SESSION_ID}', Billing::orderUrl($o))),
                'paytr' => $this->noStore(response()->view('shop.paytr', ['o' => $o, 'src' => Payments::paytrStart($o, $s, (string) $r->ip(),
                    Billing::orderUrl($o).'?sonuc=tamam', Billing::orderUrl($o).'?sonuc=hata')])),
                'bank' => tap(redirect(Billing::orderUrl($o)), fn () => $o->update(['method' => 'bank'])),
            };
        } catch (\Throwable $e) {
            Log::warning('ödeme başlatılamadı', ['order' => $o->number, 'method' => $method, 'error' => $e->getMessage()]);

            return redirect(Billing::orderUrl($o))->with('pay_error', $e instanceof \RuntimeException ? $e->getMessage() : __('Ödeme sayfası açılamadı; biraz sonra yeniden dene.'));
        }
    }

    /** iyzico, ödeme formundan sonra tarayıcıyla buraya POST eder (token); sonuç iyzico'dan sorulur */
    public function iyzico(Request $r, string $token)
    {
        $o = $this->find($token);
        if ($o->isOpen() && $o->method === 'iyzico') {
            $s = Billing::settings();
            $v = Payments::iyzicoVerify($o, $s, (string) $r->input('token'));
            $v ? Billing::markPaid($o, 'iyzico', $v[0], $v[1], $v[2]) : $o->update(['error' => __('Ödeme tamamlanmadı ya da doğrulanamadı.')]);
        }

        return redirect(Billing::orderUrl($o));
    }

    public function stripe(Request $r, string $token)
    {
        $o = $this->find($token);
        if ($o->isOpen() && $o->method === 'stripe') {
            $v = Payments::stripeVerify($o, Billing::settings(), (string) $r->query('session_id'));
            $v ? Billing::markPaid($o, 'stripe', $v[0], $v[1], $v[2]) : $o->update(['error' => __('Ödeme tamamlanmadı ya da doğrulanamadı.')]);
        }

        return redirect(Billing::orderUrl($o));
    }

    /** Stripe webhook (isteğe bağlı): tarayıcı dönmese de ödeme işlenir */
    public function stripeHook(Request $r)
    {
        $s = Billing::settings();
        $payload = (string) $r->getContent();
        if (! Payments::stripeSignatureOk($payload, (string) $r->header('Stripe-Signature'), (string) $s['stripe']['webhook_secret'])) {
            return response('bad signature', 400);
        }
        $ev = json_decode($payload, true);
        if (($ev['type'] ?? '') === 'checkout.session.completed') {
            $cs = $ev['data']['object'] ?? [];
            $o = Order::where('number', (string) ($cs['client_reference_id'] ?? ''))->where('provider_ref', (string) ($cs['id'] ?? ''))->first();
            if ($o && $o->isOpen() && ($cs['payment_status'] ?? '') === 'paid') {
                Billing::markPaid($o, 'stripe', (string) ($cs['payment_intent'] ?? $cs['id']), (int) ($cs['amount_total'] ?? -1), (string) ($cs['currency'] ?? ''));
            }
        }

        return response('ok');
    }

    /** PayTR bildirimi (sunucudan sunucuya). Karma doğruysa her zaman "OK" (PayTR yeniden denemesin) */
    public function paytr(Request $r)
    {
        $s = Billing::settings();
        $post = $r->only(['merchant_oid', 'status', 'total_amount', 'hash', 'failed_reason_msg', 'currency']);
        if (! Payments::paytrHashOk($post, $s)) {
            Log::warning('PayTR bildirimi: karma tutmadı', ['ip' => $r->ip()]);

            return response('PAYTR notification failed: bad hash', 400);
        }
        $o = Order::where('method', 'paytr')->where('provider_ref', (string) $post['merchant_oid'])->first();
        if ($o && $o->isOpen()) {
            if ($post['status'] === 'success') {
                Billing::markPaid($o, 'paytr', (string) $post['merchant_oid'], (int) $post['total_amount'], ($post['currency'] ?? 'TL') === 'TL' ? 'TRY' : (string) ($post['currency'] ?? ''));
            } else {
                $o->update(['error' => mb_substr((string) ($post['failed_reason_msg'] ?? __('Ödeme başarısız.')), 0, 500)]);
            }
        }

        return response('OK');
    }

    public function receipt(string $token)
    {
        $o = $this->find($token);
        abort_unless(in_array($o->status, ['paid', 'completed'], true), 404);

        return $this->noStore(response()->view('shop.receipt', ['o' => $o, 's' => Billing::settings()]));
    }

    public function terms(string $kind)
    {
        $this->guard();
        abort_unless(in_array($kind, ['mesafeli-satis', 'on-bilgilendirme', 'gizlilik'], true), 404);
        $s = Billing::settings();
        $key = ['mesafeli-satis' => 'distance', 'on-bilgilendirme' => 'preinfo', 'gizlilik' => 'privacy'][$kind];
        $loc = app()->getLocale() === 'en' ? 'en' : 'tr';
        $text = trim((string) ($s['terms'][$loc][$key] ?? '')) ?: trim((string) ($s['terms']['tr'][$key] ?? ''));
        $titles = ['distance' => __('Mesafeli satış sözleşmesi'), 'preinfo' => __('Ön bilgilendirme formu'), 'privacy' => __('Gizlilik ve kişisel verilerin korunması')];

        return $this->noStore(response()->view('shop.terms', ['title' => $titles[$key], 'text' => $text, 's' => $s]));
    }
}
