<?php

namespace App\Livewire\Server;

use App\Livewire\Concerns\VerifiesTwoFactor;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Zamanlanmış görevler')]
class Cron extends Component
{
    use VerifiesTwoFactor;

    public array $jobs = [];
    public array $system = [];
    public ?string $error = null;

    public bool $adding = false;
    public ?string $deleting = null;

    // Ekleme formu
    public string $preset = 'daily'; // minute | hourly | daily | weekly | monthly | reboot | custom
    public int $every = 5;
    public int $minute = 0;
    public string $time = '03:00';
    public int $weekday = 1;
    public int $monthday = 1;
    public string $custom = '';
    public string $command = '';
    public string $label = '';
    public string $otp = '';

    public const DAYS = [1 => 'Pazartesi', 2 => 'Salı', 3 => 'Çarşamba', 4 => 'Perşembe', 5 => 'Cuma', 6 => 'Cumartesi', 0 => 'Pazar'];

    public function mount(NoneCore $core): void
    {
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $r = $core->call('cron.list');
            $this->jobs = $r['jobs'] ?? [];
            $this->system = $r['system'] ?? [];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    /** Formdaki seçimden cron ifadesi */
    public function expression(): string
    {
        [$h, $m] = array_map('intval', explode(':', $this->time.':0'));

        return match ($this->preset) {
            'minute' => '*/'.max(1, min(59, $this->every)).' * * * *',
            'hourly' => max(0, min(59, $this->minute)).' * * * *',
            'daily' => "{$m} {$h} * * *",
            'weekly' => "{$m} {$h} * * {$this->weekday}",
            'monthly' => "{$m} {$h} {$this->monthday} * *",
            'reboot' => '@reboot',
            default => trim(preg_replace('/\s+/', ' ', $this->custom)),
        };
    }

    /** Sık kullanılan ifadeleri Türkçe anlatır; anlatamazsa null */
    public static function describe(string $e): ?string
    {
        $special = ['@reboot' => __('Sunucu her açıldığında'), '@hourly' => __('Her saat başı'), '@daily' => __('Her gün 00:00'), '@midnight' => __('Her gün 00:00'),
            '@weekly' => __('Her pazar 00:00'), '@monthly' => __('Her ayın 1\'i 00:00'), '@yearly' => __('Her yıl 1 Ocak 00:00'), '@annually' => __('Her yıl 1 Ocak 00:00')];
        if (isset($special[$e])) {
            return $special[$e];
        }
        $f = preg_split('/\s+/', $e);
        if (count($f) !== 5) {
            return null;
        }
        [$mi, $ho, $dom, $mon, $dow] = $f;
        $num = fn ($x) => ctype_digit($x);
        $at = fn () => sprintf('%02d:%02d', $ho, $mi);
        if (preg_match('#^\*/(\d+)$#', $mi, $x) && $ho.$dom.$mon.$dow === '****') {
            return $x[1] === '1' ? __('Her dakika') : __('Her :n dakikada bir', ['n' => $x[1]]);
        }
        if ($mi === '*' && $ho.$dom.$mon.$dow === '****') {
            return 'Her dakika';
        }
        if ($num($mi) && $ho.$dom.$mon.$dow === '****') {
            return 'Her saat, '.sprintf('%02d', $mi).'. dakikada';
        }
        if ($num($mi) && preg_match('#^\*/(\d+)$#', $ho, $x) && $dom.$mon.$dow === '***') {
            return "Her {$x[1]} saatte bir, ".sprintf('%02d', $mi).'. dakikada';
        }
        if ($num($mi) && $num($ho) && $mon === '*') {
            if ($dom === '*' && $dow === '*') {
                return __('Her gün ').$at();
            }
            if ($dom === '*' && $num($dow) && isset(self::DAYS[(int) $dow % 7])) {
                return __('Her :day ', ['day' => mb_strtolower(__(self::DAYS[(int) $dow % 7]))]).$at();
            }
            if ($dom === '*' && $dow === '1-5') {
                return __('Hafta içi her gün ').$at();
            }
            if ($num($dom) && $dow === '*') {
                return __('Her ayın :dom\'i ', ['dom' => $dom]).$at();
            }
        }

        return null;
    }

    public function openAdd(): void
    {
        $this->resetErrorBag();
        $this->reset('preset', 'every', 'minute', 'time', 'weekday', 'monthday', 'custom', 'command', 'label', 'otp');
        $this->adding = true;
    }

    public function close(): void
    {
        $this->reset('adding', 'deleting', 'otp');
    }

    public function add(NoneCore $core): void
    {
        $this->resetErrorBag();
        $this->validate([
            'preset' => ['required', 'in:minute,hourly,daily,weekly,monthly,reboot,custom'],
            'every' => ['integer', 'between:1,59'],
            'minute' => ['integer', 'between:0,59'],
            'time' => ['required_if:preset,daily,weekly,monthly', 'date_format:H:i'],
            'weekday' => ['integer', 'between:0,6'],
            'monthday' => ['integer', 'between:1,28'],
            'custom' => ['required_if:preset,custom', 'nullable', 'max:100'],
            'command' => ['required', 'max:1000', 'not_regex:/[%\r\n]/'],
            'label' => ['nullable', 'max:80'],
        ], [
            'command.not_regex' => __('Komut tek satır olmalı ve % içermemeli; gerekirse komutu bir betik dosyasına yaz.'),
            'monthday.between' => __('Her ay çalışması için 1–28 arası bir gün seç.'),
        ], ['custom' => __('cron ifadesi'), 'command' => __('komut'), 'label' => __('etiket'), 'time' => __('saat'), 'monthday' => __('ayın günü')]);

        // 2FA en son: kod bir kez kullanılabilir
        if (! $this->verifyOtp($this->otp)) {
            return;
        }
        try {
            $core->call('cron.add', ['schedule' => $this->expression(), 'command' => trim($this->command), 'label' => trim($this->label)]);
            $this->dispatch('toast', type: 'ok', message: __('Görev eklendi.'));
            $this->close();
        } catch (NoneCoreException $e) {
            $this->addError($this->preset === 'custom' && (str_contains($e->getMessage(), 'zamanlama') || str_contains($e->getMessage(), 'schedule')) ? 'custom' : 'command', $e->getMessage());
        }
        $this->load($core);
    }

    public function toggle(NoneCore $core, string $id): void
    {
        $job = collect($this->jobs)->firstWhere('id', $id);
        if (! $job) {
            return;
        }
        try {
            $core->call('cron.toggle', ['id' => $id, 'enabled' => ! $job['enabled']]);
            $this->dispatch('toast', type: 'ok', message: $job['enabled'] ? __('Görev durduruldu.') : __('Görev etkin.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function askDelete(string $id): void
    {
        $this->deleting = $id;
    }

    public function destroy(NoneCore $core): void
    {
        try {
            $core->call('cron.remove', ['id' => $this->deleting]);
            $this->dispatch('toast', type: 'ok', message: __('Görev silindi.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->close();
        $this->load($core);
    }

    public function render()
    {
        return view('livewire.server.cron', ['preview' => $this->expression()]);
    }
}
