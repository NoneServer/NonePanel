<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\Order;
use App\Services\Billing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Faturalama API'si (0.1.7): kendi sitesinde satış yapan, siparişi panele bırakır.
 *  - POST /orders: yeni hesap ya da süre uzatma siparişi → ödeme sayfası adresi (payment_url). Ödeme panelin sayfasında alınır.
 *  - POST /orders/{no}/paid: ödemeyi kendi sisteminde aldıysan bildirirsin; hesap açılır / süre uzar.
 * Tutar her zaman panelde, paket fiyatından hesaplanır; istemcinin gönderdiği tutar yok sayılır.
 */
class OrdersApi
{
    private function ok(mixed $data, int $status = 200)
    {
        return response()->json(['ok' => true, 'data' => $data], $status);
    }

    private function fail(string $code, string $message, int $status = 422, array $fields = [])
    {
        return response()->json(['ok' => false, 'error' => array_filter(['code' => $code, 'message' => $message, 'fields' => $fields ?: null])], $status);
    }

    private function view(Order $o): array
    {
        return ['number' => $o->number, 'kind' => $o->kind, 'status' => $o->status, 'package' => $o->package_name, 'period' => $o->period, 'domain' => $o->domain,
            'account' => $o->account?->username, 'net' => $o->net, 'vat' => $o->vat, 'vat_rate' => $o->vat_rate / 100, 'total' => $o->total, 'currency' => $o->currency,
            'amounts_in' => 'minor_units', 'method' => $o->method, 'paid_at' => $o->paid_at?->toIso8601String(), 'completed_at' => $o->completed_at?->toIso8601String(),
            'error' => $o->error, 'payment_url' => $o->isOpen() ? Billing::orderUrl($o) : null, 'created_at' => $o->created_at?->toIso8601String()];
    }

    public function index(Request $r)
    {
        $q = Order::with('account')->latest('id');
        if ($st = $r->query('status')) {
            $q->where('status', (string) $st);
        }
        if ($acc = $r->query('account')) {
            $q->whereHas('account', fn ($w) => $w->where('username', (string) $acc));
        }

        return $this->ok($q->limit(min(200, max(1, (int) $r->query('limit', 50))))->get()->map(fn ($o) => $this->view($o))->values());
    }

    public function show(string $number)
    {
        $o = Order::with('account')->where('number', $number)->first();

        return $o ? $this->ok($this->view($o)) : $this->fail('not_found', __('Sipariş bulunamadı.'), 404);
    }

    public function store(Request $r)
    {
        if (! Billing::enabled()) {
            return $this->fail('billing_disabled', __('Faturalama kapalı (Faturalama ayarları).'), 409);
        }
        $in = $r->all();
        $in['domain'] = rtrim(strtolower(trim(preg_replace('#^(https?://)?(www\.)?#i', '', (string) ($in['domain'] ?? '')))), '/.');
        $v = Validator::make($in, [
            'kind' => ['required', 'in:new,renew'],
            'package' => ['required_if:kind,new'],
            'account' => ['required_if:kind,renew', 'nullable', 'exists:accounts,username'],
            'period' => ['required', 'in:monthly,yearly'],
            'domain' => ['required_if:kind,new', 'nullable', 'max:253', 'regex:/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+(xn--[a-z0-9-]{1,59}|[a-z]{2,63})$/', 'unique:accounts,domain'],
            'customer' => ['required', 'array'],
            'customer.name' => ['required', 'string', 'max:120'],
            'customer.email' => ['required', 'email:rfc', 'max:190'],
            'customer.phone' => ['nullable', 'string', 'max:20'],
            'customer.address' => ['nullable', 'string', 'max:300'],
            'customer.city' => ['nullable', 'string', 'max:60'],
            'customer.country' => ['nullable', 'string', 'max:60'],
            'customer.company' => ['nullable', 'string', 'max:160'],
            'customer.tax_id' => ['nullable', 'regex:/^\d{10,11}$/'],
            'customer.tax_office' => ['nullable', 'string', 'max:80'],
        ]);
        if ($v->fails()) {
            return $this->fail('invalid_params', $v->errors()->first(), 422, $v->errors()->toArray());
        }
        $a = $in['kind'] === 'renew' ? Account::with('package')->where('username', $in['account'])->first() : null;
        $p = $a ? $a->package : \App\Models\Package::shared()->where(fn ($q) => $q->where('id', $in['package'])->orWhere('name', $in['package']))->first();
        if (! $p) {
            return $this->fail('invalid_params', __('Paket bulunamadı.'));
        }
        $c = collect($in['customer'])->only(['name', 'email', 'phone', 'address', 'city', 'country', 'company', 'tax_id', 'tax_office'])->all();
        try {
            $o = Billing::createOrder($in['kind'], $p, $in['period'], $c, $a ? $a->domain : $in['domain'], $a, (string) $r->ip(), 'api');
        } catch (\InvalidArgumentException $e) {
            return $this->fail('invalid_params', $e->getMessage());
        }
        if ($r->boolean('notify', false)) {
            \App\Services\BillingMail::orderCreated($o);
        }

        return $this->ok($this->view($o->fresh('account')), 201);
    }

    /** Ödemeyi kendi sisteminde aldıysan bildir (yalnızca bekleyen sipariş; tutar panelde tutulanla aynı sayılır) */
    public function paid(Request $r, string $number)
    {
        $o = Order::where('number', $number)->first();
        if (! $o) {
            return $this->fail('not_found', __('Sipariş bulunamadı.'), 404);
        }
        if (! $o->isOpen()) {
            return $this->fail('conflict', __('Sipariş ödeme beklemiyor (durum: :s).', ['s' => $o->status]), 409);
        }
        $ref = mb_substr((string) $r->input('reference', ''), 0, 100);
        Billing::markPaid($o, 'api', 'api:'.($r->attributes->get('np_api')?->name ?? '?').($ref !== '' ? ':'.$ref : ''), null, null);
        Log::info('sipariş API ile ödendi bildirildi', ['order' => $o->number, 'token' => $r->attributes->get('np_api')?->name]);

        return $this->ok($this->view($o->fresh('account')));
    }
}
