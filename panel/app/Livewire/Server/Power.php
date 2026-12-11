<?php

namespace App\Livewire\Server;

use App\Livewire\Concerns\VerifiesTwoFactor;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Güç yönetimi')]
class Power extends Component
{
    use VerifiesTwoFactor;

    public array $status = [];
    public ?string $error = null;

    /** Açık pencere: reboot | poweroff | cancel */
    public ?string $pending = null;
    public string $when = 'now';      // now | delay | at
    public int $delay = 15;
    public string $at = '';           // datetime-local (sunucu saat dilimi)
    public string $message = '';
    public bool $force = false;
    public string $otp = '';
    public ?int $startedIn = null;    // "hemen" verildiyse kaç saniye sonra

    public function mount(NoneCore $core): void
    {
        $this->refresh($core);
    }

    public function refresh(NoneCore $core): void
    {
        try {
            $this->status = $core->call('system.power.status');
            $this->error = null;
            Cache::put('np.power', $this->status, now()->addMinutes(10));
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function ask(string $kind): void
    {
        if (! in_array($kind, ['reboot', 'poweroff', 'cancel'], true)) {
            return;
        }
        $this->resetErrorBag();
        $this->reset('when', 'delay', 'message', 'force', 'otp');
        $this->at = now()->addHour()->startOfHour()->format('Y-m-d\TH:i');
        $this->pending = $kind;
    }

    public function close(): void
    {
        $this->reset('pending', 'otp');
    }

    public function confirm(NoneCore $core): void
    {
        $kind = $this->pending;
        if (! $kind) {
            return;
        }
        $this->resetErrorBag();

        try {
            if ($kind === 'cancel') {
                $core->call('system.power', ['action' => 'cancel']);
                $this->dispatch('toast', type: 'ok', message: __('Planlanmış işlem iptal edildi.'));
                $this->reset('pending');
                $this->refresh($core);

                return;
            }

            $this->validate([
                'when' => ['required', 'in:now,delay,at'],
                'delay' => ['required_if:when,delay', 'integer', 'between:1,44640'],
                'at' => ['required_if:when,at', 'nullable', 'date_format:Y-m-d\TH:i'],
                'message' => ['nullable', 'max:120', 'regex:/^[\pL\pN .,:!?()-]*$/u'],
            ], ['message.regex' => __('Mesajda yalnızca harf, rakam, boşluk ve . , : ! ? ( ) - kullanılabilir.')],
                ['delay' => __('dakika'), 'at' => __('zaman'), 'message' => __('mesaj')]);

            $params = ['action' => $kind, 'message' => trim($this->message), 'force' => $this->force];
            if ($this->when === 'now') {
                $params['delay_min'] = 0;
            } elseif ($this->when === 'delay') {
                $params['delay_min'] = $this->delay;
            } else {
                $t = Carbon::createFromFormat('Y-m-d\TH:i', $this->at, config('app.timezone'));
                if ($t->lessThanOrEqualTo(now()->addMinute()) || $t->greaterThan(now()->addDays(31))) {
                    $this->addError('at', __('Zaman en az 1 dakika, en fazla 31 gün ileride olmalı.'));

                    return;
                }
                $params['at'] = $t->toRfc3339String();
            }

            // 2FA en son: kullanıcı form hatası yüzünden kodunu boşa harcamasın (kod bir kez kullanılabilir)
            if (! $this->verifyOtp($this->otp)) {
                return;
            }

            $res = $core->call('system.power', $params);
            $verb = $kind === 'reboot' ? __('yeniden başlatılıyor') : __('kapatılıyor');
            if ($this->when === 'now') {
                $this->startedIn = $res['in_sec'] ?? 5;
                Cache::forget('np.power');
                $this->dispatch('toast', type: 'ok', message: __('Sunucu :verb. Bağlantı birazdan kesilecek.', ['verb' => $verb]));
            } else {
                $this->dispatch('toast', type: 'ok', message: __('İşlem planlandı: ').Carbon::parse($res['status']['at'])->timezone(config('app.timezone'))->translatedFormat('j F H:i').'.');
            }
            $this->reset('pending', 'otp');
            $this->refresh($core);
        } catch (NoneCoreException $e) {
            if ($e->errorCode === 'updates_running') {
                $this->addError('force', __('Şu an işletim sistemi güncellemesi sürüyor. Bitmesini beklemen önerilir; yine de devam etmek için kutuyu işaretle.'));

                return;
            }
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.server.power');
    }
}
