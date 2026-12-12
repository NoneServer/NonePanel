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
    public ?string $plain = null;
    public ?int $revoking = null;

    public function open(): void
    {
        $this->resetErrorBag();
        $this->reset('name', 'ips', 'expires', 'otp', 'plain');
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
        ], [], ['name' => __('ad'), 'abilities' => __('yetkiler'), 'expires' => __('bitiş tarihi')]);
        $ips = collect(preg_split('/[\s,]+/', trim($this->ips)))->filter()->values();
        foreach ($ips as $ip) {
            $base = explode('/', $ip)[0];
            if (! filter_var($base, FILTER_VALIDATE_IP) || (str_contains($ip, '/') && ! ctype_digit(explode('/', $ip)[1] ?? ''))) {
                $this->addError('ips', __('Geçersiz IP ya da ağ: :ip', ['ip' => $ip]));

                return;
            }
        }
        if (! $this->verifyOtp($this->otp)) {
            return;
        }
        [, $plain] = ApiToken::issue(trim($this->name), $this->abilities, $ips->all(), $this->expires ? now()->parse($this->expires)->endOfDay() : null, auth()->id());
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

    public function render()
    {
        return view('livewire.api.keys', [
            'tokens' => ApiToken::orderByRaw('revoked_at IS NOT NULL')->latest()->get(),
            'base' => url('/api/v1'),
        ])->title(__('API anahtarları'));
    }
}
