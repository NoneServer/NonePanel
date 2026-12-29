<?php

namespace App\Livewire\Api;

use App\Livewire\Concerns\VerifiesTwoFactor;
use App\Models\ApiToken;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** API anahtarları (karar #100): oluşturma 2FA kodu ister; anahtar bir kez gösterilir, panelde yalnızca karması kalır. */
#[Layout('layouts::app')]
class Keys extends Component
{
    use VerifiesTwoFactor;

    public bool $creating = false;
    public string $name = '';
    public array $abilities = ['accounts:read'];
    public string $ips = '';
    public string $expires = '';
    public string $otp = '';

    public string $safeOtp = '';
    public ?string $plain = null;
    public ?int $revoking = null;
    public string $rate = '';

    // faturalama anahtar şablonu ve güvenlik ayarları (0.1.7)
    public bool $billingPreset = false;

    public int $deleteDelay = 7;

    public int $bulkLimit = 20;

    // webhook'lar (0.1.4)
    public bool $hookOpen = false;
    public string $hName = '';
    public string $hUrl = '';
    public array $hEvents = ['account.created', 'account.suspended', 'account.deleted', 'alert.critical'];
    public ?string $hSecret = null;
    public ?int $hDeleting = null;
    public ?int $hViewing = null;

    public function mount(): void
    {
        $this->deleteDelay = (int) \App\Models\Setting::get('api.delete_delay_days', 7);
        $this->bulkLimit = (int) \App\Models\Setting::get('api.bulk_limit', 20);
    }

    /** API'den silme bekleme süresi ve saatlik toplu işlem sınırı */
    public function saveSafety(): void
    {
        $this->validate(['deleteDelay' => ['required', 'integer', 'between:0,90'], 'bulkLimit' => ['required', 'integer', 'between:0,1000']], [],
            ['deleteDelay' => __('bekleme süresi'), 'bulkLimit' => __('saatlik sınır')]);
        // korumayı gevşetmek (bekleme kısalıyor / sınır kalkıyor ya da artıyor) iki adımlı doğrulama ister
        $oldDelay = (int) \App\Models\Setting::get('api.delete_delay_days', 7);
        $oldLimit = (int) \App\Models\Setting::get('api.bulk_limit', 20);
        $looser = (int) $this->deleteDelay < $oldDelay || ((int) $this->bulkLimit === 0 && $oldLimit !== 0) || ($oldLimit !== 0 && (int) $this->bulkLimit > $oldLimit);
        if ($looser && ! $this->verifyOtp($this->safeOtp, 'safeOtp')) {
            return;
        }
        $this->safeOtp = '';
        \App\Models\Setting::put('api.delete_delay_days', $this->deleteDelay);
        \App\Models\Setting::put('api.bulk_limit', $this->bulkLimit);
        \Illuminate\Support\Facades\Log::info('API güvenlik ayarları değişti', ['delete_delay_days' => $this->deleteDelay, 'bulk_limit' => $this->bulkLimit, 'by' => auth()->user()->email]);
        $this->dispatch('toast', type: 'ok', message: __('Kaydedildi.'));
    }

    /** Faturalama sistemi için önerilen yetkiler: silme yok, IP zorunlu */
    public function useBillingPreset(): void
    {
        $this->billingPreset = true;
        $this->name = $this->name !== '' ? $this->name : __('Faturalama');
        $this->abilities = ['accounts:read', 'accounts:write', 'accounts:login', 'packages:read'];
    }

    public function open(): void
    {
        $this->resetErrorBag();
        $this->reset('name', 'ips', 'expires', 'otp', 'plain', 'rate', 'billingPreset');
        $this->abilities = ['accounts:read'];
        $this->creating = true;
    }

    public function create(): void
    {
        $this->resetErrorBag();
        $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['in:'.implode(',', array_keys(ApiToken::ABILITIES))],
            'expires' => ['nullable', 'date_format:Y-m-d', 'after:today'],
            'rate' => ['nullable', 'integer', 'min:1', 'max:6000'],
        ], [], ['name' => __('ad'), 'abilities' => __('yetkiler'), 'expires' => __('bitiş tarihi'), 'rate' => __('istek sınırı')]);
        $ips = collect(preg_split('/[\s,]+/', trim($this->ips)))->filter()->values();
        foreach ($ips as $ip) {
            $base = explode('/', $ip)[0];
            if (! filter_var($base, FILTER_VALIDATE_IP) || (str_contains($ip, '/') && ! ctype_digit(explode('/', $ip)[1] ?? ''))) {
                $this->addError('ips', __('Geçersiz IP ya da ağ: :ip', ['ip' => $ip]));

                return;
            }
        }
        if ($this->billingPreset && $ips->isEmpty()) {
            $this->addError('ips', __('Faturalama anahtarı yalnızca faturalama sisteminin sunucusundan kullanılmalı: IP adresini yaz.'));

            return;
        }
        if (! $this->verifyOtp($this->otp)) {
            return;
        }
        [$tok, $plain] = ApiToken::issue(trim($this->name), $this->abilities, $ips->all(), $this->expires ? now()->parse($this->expires)->endOfDay() : null, auth()->id());
        if ($this->rate !== '') {
            $tok->forceFill(['rate_limit' => (int) $this->rate])->save();
        }
        \Illuminate\Support\Facades\Log::info('API anahtarı oluşturuldu', ['name' => $this->name, 'by' => auth()->user()->email, 'abilities' => $this->abilities]);
        $this->plain = $plain;
        $this->otp = '';
    }

    public function revoke(): void
    {
        $t = ApiToken::find($this->revoking);
        if ($t && ! $t->revoked_at) {
            $t->forceFill(['revoked_at' => now()])->save();
            \Illuminate\Support\Facades\Log::info('API anahtarı iptal edildi', ['name' => $t->name, 'by' => auth()->user()->email]);
            $this->dispatch('toast', type: 'ok', message: __('Anahtar iptal edildi; bu anahtarla yapılan istekler artık reddedilir.'));
        }
        $this->revoking = null;
    }

    // ---------------------------------------------------------------- webhook'lar

    public function openHook(): void
    {
        $this->resetErrorBag();
        $this->reset('hName', 'hUrl', 'hSecret', 'otp');
        $this->hEvents = ['account.created', 'account.suspended', 'account.deleted', 'alert.critical'];
        $this->hookOpen = true;
    }

    public function createHook(): void
    {
        $this->resetErrorBag();
        $this->validate([
            'hName' => ['required', 'string', 'max:80'],
            'hUrl' => ['required', 'url:https', 'max:500'],
            'hEvents' => ['required', 'array', 'min:1'],
            'hEvents.*' => ['in:'.implode(',', array_keys(\App\Models\Webhook::EVENTS))],
        ], [], ['hName' => __('ad'), 'hUrl' => __('adres'), 'hEvents' => __('olaylar')]);
        if (\App\Models\Webhook::count() >= 20) {
            $this->addError('hName', __('En fazla 20 webhook eklenebilir.'));

            return;
        }
        $t = \App\Services\Webhooks::target($this->hUrl);
        if (is_string($t)) {
            $this->addError('hUrl', $t);

            return;
        }
        if (! $this->verifyOtp($this->otp)) {
            return;
        }
        $secret = \App\Models\Webhook::newSecret();
        \App\Models\Webhook::create(['name' => trim($this->hName), 'url' => $this->hUrl, 'secret' => $secret, 'events' => array_values($this->hEvents), 'enabled' => true, 'created_by' => auth()->id()]);
        \Illuminate\Support\Facades\Log::info('webhook eklendi', ['name' => $this->hName, 'url' => $this->hUrl, 'by' => auth()->user()->email]);
        $this->hSecret = $secret;
        $this->otp = '';
    }

    public function toggleHook(int $id): void
    {
        if ($w = \App\Models\Webhook::find($id)) {
            $w->forceFill(['enabled' => ! $w->enabled, 'fails' => 0])->save();
            $this->dispatch('toast', type: 'ok', message: $w->enabled ? __('Webhook açıldı.') : __('Webhook kapatıldı.'));
        }
    }

    /** deneme olayı (ping): hemen gönderilir, sonuç bildirilir */
    public function testHook(int $id): void
    {
        $w = \App\Models\Webhook::find($id);
        if (! $w) {
            return;
        }
        $uuid = (string) \Illuminate\Support\Str::uuid();
        $d = \App\Models\WebhookDelivery::create(['webhook_id' => $w->id, 'uuid' => $uuid, 'event' => 'ping', 'state' => 'pending',
            'payload' => json_encode(['id' => $uuid, 'event' => 'ping', 'created_at' => now()->toIso8601String(), 'data' => ['message' => 'NonePanel webhook test']], JSON_UNESCAPED_SLASHES)]);
        $was = $w->enabled;
        $w->enabled = true; // kapalı olanı da denemek için (kaydedilmez)
        $d->setRelation('webhook', $w);
        $ok = \App\Services\Webhooks::deliver($d);
        if (! $ok) {
            $d->update(['state' => 'failed', 'next_at' => null]); // deneme yeniden gönderilmez
        }
        if (! $was) {
            $w->forceFill(['enabled' => false])->save();
        }
        $d->refresh();
        $this->dispatch('toast', type: $ok ? 'ok' : 'error', message: $ok ? __('Deneme teslim edildi (HTTP :s, :ms ms).', ['s' => $d->status, 'ms' => $d->ms]) : __('Deneme teslim edilemedi: :e', ['e' => $d->error]));
    }

    public function deleteHook(): void
    {
        if ($w = \App\Models\Webhook::find($this->hDeleting)) {
            $w->delete();
            \Illuminate\Support\Facades\Log::info('webhook silindi', ['name' => $w->name, 'by' => auth()->user()->email]);
            $this->dispatch('toast', type: 'ok', message: __('Webhook silindi.'));
        }
        $this->hDeleting = null;
    }

    public function render()
    {
        return view('livewire.api.keys', [
            'tokens' => ApiToken::orderByRaw('revoked_at IS NOT NULL')->latest()->get(),
            'hooks' => \App\Models\Webhook::latest()->get(),
            'deliveries' => $this->hViewing ? \App\Models\WebhookDelivery::where('webhook_id', $this->hViewing)->latest('id')->limit(20)->get() : collect(),
            'base' => url('/api/v1'),
        ])->title(__('API anahtarları'));
    }
}
