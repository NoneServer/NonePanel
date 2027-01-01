<?php

namespace App\Livewire\Billing;

use App\Livewire\Concerns\VerifiesTwoFactor;
use App\Services\Billing;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Faturalama ayarları (0.1.7). Gizli anahtarlar formda hiç gösterilmez: boş bırakılırsa eskisi kalır.
 * Ödeme yöntemi ve anahtar değişikliği 2FA kodu ister.
 */
#[Layout('layouts::app')]
class Settings extends Component
{
    use VerifiesTwoFactor;

    public string $tab = 'general';

    public array $s = [];

    public array $has = []; // hangi gizli anahtar kayıtlı (değeri değil)

    public string $vat = '20';

    public string $otp = '';

    public string $termsLang = 'tr';

    /** önizlemesi açık düzenleyiciler (x-md-editor kimlikleri) */
    public array $previewing = [];

    public function mount(): void
    {
        $this->fill_();
    }

    private function fill_(): void
    {
        $full = Billing::settings();
        foreach (Billing::SECRETS as $k) {
            $this->has[str_replace('.', '_', $k)] = (string) data_get($full, $k) !== '';
            data_set($full, $k, '');
        }
        $this->s = $full;
        $this->vat = rtrim(rtrim(number_format($full['vat_rate'] / 100, 2, '.', ''), '0'), '.');
    }

    public function togglePreview(string $id): void
    {
        $this->previewing[$id] = ! ($this->previewing[$id] ?? false);
    }

    public function save(): void
    {
        $this->resetErrorBag();
        $this->validate([
            's.currency' => ['required', 'in:TRY,USD,EUR,GBP'],
            'vat' => ['required', 'numeric', 'between:0,100'],
            's.price_mode' => ['required', 'in:excl,incl'],
            's.order_prefix' => ['required', 'regex:/^[A-Z]{1,6}$/'],
            's.company.name' => ['nullable', 'string', 'max:160'], 's.company.address' => ['nullable', 'string', 'max:400'],
            's.company.tax_office' => ['nullable', 'string', 'max:80'], 's.company.tax_no' => ['nullable', 'string', 'max:20'],
            's.company.phone' => ['nullable', 'string', 'max:30'], 's.company.email' => ['nullable', 'email:rfc', 'max:190'], 's.company.mersis' => ['nullable', 'string', 'max:20'],
            's.bank.holder' => ['nullable', 'string', 'max:120'], 's.bank.bank' => ['nullable', 'string', 'max:80'],
            's.bank.iban' => ['nullable', 'regex:/^[A-Z]{2}\d{2}[A-Z0-9 ]{10,34}$/'], 's.bank.note' => ['nullable', 'string', 'max:300'],
            's.iyzico.api_key' => ['nullable', 'string', 'max:200'], 's.iyzico.secret_key' => ['nullable', 'string', 'max:200'],
            's.paytr.merchant_id' => ['nullable', 'regex:/^\d{1,12}$/'], 's.paytr.merchant_key' => ['nullable', 'string', 'max:100'], 's.paytr.merchant_salt' => ['nullable', 'string', 'max:100'],
            's.stripe.secret_key' => ['nullable', 'regex:/^(sk|rk)_(test|live)_[A-Za-z0-9]{10,200}$/'], 's.stripe.webhook_secret' => ['nullable', 'regex:/^whsec_[A-Za-z0-9]{10,200}$/'],
            's.terms.*.*' => ['nullable', 'string', 'max:60000'],
        ], ['s.bank.iban.regex' => __('IBAN TR ile başlamalı (ör. TR12 0006 …).'), 's.stripe.secret_key.regex' => __('Stripe gizli anahtarı sk_live_ ya da sk_test_ ile başlar.')],
            ['s.currency' => __('para birimi'), 'vat' => __('KDV oranı'), 's.order_prefix' => __('sipariş öneki')]);
        $old = Billing::settings();
        // ödeme yöntemleri ya da anahtarlar değişiyorsa 2FA kodu iste
        $sensitive = false;
        foreach (['iyzico', 'paytr', 'stripe', 'bank'] as $m) {
            foreach ($this->s[$m] as $k => $v) {
                if (in_array("$m.$k", Billing::SECRETS, true) ? (string) $v !== '' : $v != $old[$m][$k]) {
                    $sensitive = true;
                }
            }
        }
        if ($sensitive && ! $this->verifyOtp($this->otp)) {
            return;
        }
        $s = $this->s;
        $s['vat_rate'] = (int) round((float) $this->vat * 100);
        $s['bank']['iban'] = strtoupper(str_replace(' ', '', (string) $s['bank']['iban']));
        Billing::save($s);
        Log::info('faturalama ayarları değişti', ['by' => auth()->user()->email, 'enabled' => (bool) $s['enabled'], 'methods' => Billing::methods()]);
        $this->otp = '';
        $this->fill_();
        $this->dispatch('toast', type: 'ok', message: Billing::enabled() && ! Billing::methods() ? __('Kaydedildi. Uyarı: kullanılabilir ödeme yöntemi yok; sipariş sayfası ödeme almaz.') : __('Kaydedildi.'));
    }

    public function render()
    {
        $base = \App\Support\Panel::userPublicUrl('');

        return view('livewire.billing.settings', ['methods' => Billing::methods(), 'shopUrl' => $base.'satin-al',
            'paytrNotify' => $base.'_np/odeme/paytr', 'stripeHook' => $base.'_np/odeme/stripe-webhook'])->title(__('Faturalama ayarları'));
    }
}
