<?php

namespace App\Livewire\Customer;

use App\Services\CustomerCore;
use App\Services\Features;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Müşteri zamanlanmış görevleri (karar #96): görevler hesabın kaynak sınırları içinde, web terminaliyle aynı
 * kafeste ve hesap kullanıcısı olarak çalışır; çıktı ~/logs/cron.log'a eklenir. Paket özelliği "cron".
 */
#[Layout('layouts::user')]
class Cron extends Component
{
    public const PRESETS = [
        '*/5 * * * *' => 'Her 5 dakikada',
        '*/15 * * * *' => 'Her 15 dakikada',
        '0 * * * *' => 'Her saat başı',
        '0 3 * * *' => 'Her gün 03:00',
        '0 3 * * 1' => 'Her pazartesi 03:00',
        '0 3 1 * *' => 'Her ayın 1\'i 03:00',
        '* * * * *' => 'Her dakika',
    ];

    /** Komut şablonları (karar #140): {php} sürümün PHP'si, {home} hesabın klasörü */
    public const TEMPLATES = [
        'php' => ['PHP betiği çalıştır', '{php} {home}/public_html/gorev.php', 'Sitendeki bir PHP dosyasını çalıştırır (ör. rapor, e-posta kuyruğu, temizlik).'],
        'url' => ['Bir adresi çağır', 'curl -fsS https://{domain}/cron >/dev/null', 'Sitendeki bir adresi ziyaret eder; birçok sistemin "cron adresi" için uygundur.'],
        'artisan' => ['Laravel zamanlayıcısı', 'cd {home}/public_html && {php} artisan schedule:run', 'Laravel uygulamalarının zamanlanmış işlerini çalıştırır (her dakika önerilir).'],
        'clean' => ['Eski geçici dosyaları sil', 'find {home}/tmp -type f -mtime +7 -delete', 'tmp klasöründe 7 günden eski dosyaları siler.'],
        'backup' => ['Klasörü arşivle', 'tar -czf {home}/backups/site-$(date +\\%F).tar.gz -C {home} public_html', 'public_html klasörünü tarihli bir arşive yedekler (backups klasörüne). Cron\'da % işareti \\% olarak yazılır.'],
    ];

    /** özel zamanlama alanları: dakika, saat, ayın günü, ay, haftanın günü */
    public array $parts = ['0', '3', '*', '*', '*'];

    public array $jobs = [];
    public int $max = 30;
    public ?string $error = null;

    public ?string $modal = null; // add | edit | delete
    public ?string $editing = null;
    public string $preset = '0 3 * * *';
    public string $schedule = '0 3 * * *';
    public string $command = '';
    public string $label = '';

    public function mount(CustomerCore $core): void
    {
        if (! Features::effective(auth('customer')->user(), 'cron')) {
            $this->redirectRoute('u.dashboard', navigate: true);

            return;
        }
        $this->load($core);
    }

    public function load(CustomerCore $core): void
    {
        try {
            $r = $core->call('acron.list', timeout: 30);
            $this->jobs = $r['jobs'] ?? [];
            $this->max = (int) ($r['max'] ?? 30);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function updatedPreset(): void
    {
        if ($this->preset !== 'custom') {
            $this->schedule = $this->preset;
        }
        $this->parts = array_pad(preg_split('/\s+/', trim($this->schedule)), 5, '*');
    }

    public function updatedParts(): void
    {
        $this->parts = array_map(fn ($p) => preg_replace('/\s+/', '', (string) $p) ?: '*', array_slice($this->parts, 0, 5));
        $this->schedule = implode(' ', $this->parts);
        $this->preset = array_key_exists($this->schedule, self::PRESETS) ? $this->schedule : 'custom';
    }

    public function updatedSchedule(): void
    {
        $this->parts = array_pad(array_slice(preg_split('/\s+/', trim($this->schedule)), 0, 5), 5, '*');
        $this->preset = array_key_exists(trim($this->schedule), self::PRESETS) ? trim($this->schedule) : 'custom';
    }

    public function template(string $k): void
    {
        $t = self::TEMPLATES[$k] ?? null;
        if (! $t) {
            return;
        }
        $me = auth('customer')->user();
        $this->command = strtr($t[1], ['{php}' => $this->phpBin(), '{home}' => '/home/'.$me->username, '{domain}' => $me->domain]);
        if ($this->label === '') {
            $this->label = __($t[0]);
        }
        if ($k === 'artisan') {
            $this->preset = $this->schedule = '* * * * *';
            $this->updatedPreset();
        }
    }

    public function open(string $modal, string $id = ''): void
    {
        $this->resetErrorBag();
        $this->editing = $id ?: null;
        if ($modal === 'add') {
            $this->reset('command', 'label');
            $this->preset = $this->schedule = '0 3 * * *';
            $this->parts = ['0', '3', '*', '*', '*'];
        } elseif ($modal === 'edit') {
            $j = collect($this->jobs)->firstWhere('id', $id);
            if (! $j) {
                return;
            }
            $this->schedule = $j['schedule'];
            $this->preset = array_key_exists($j['schedule'], self::PRESETS) ? $j['schedule'] : 'custom';
            $this->parts = array_pad(preg_split('/\s+/', trim($j['schedule'])), 5, '*');
            $this->command = $j['command'];
            $this->label = $j['label'] ?? '';
        }
        $this->modal = $modal;
    }

    public function save(CustomerCore $core): void
    {
        $this->resetErrorBag();
        $p = ['schedule' => trim($this->schedule), 'command' => trim($this->command), 'label' => trim($this->label)];
        try {
            if ($this->modal === 'edit' && $this->editing) {
                $core->call('acron.update', $p + ['id' => $this->editing], timeout: 30);
            } else {
                $core->call('acron.add', $p, timeout: 30);
            }
            $this->modal = null;
            $this->dispatch('toast', type: 'ok', message: __('Görev kaydedildi.'));
            $this->load($core);
        } catch (NoneCoreException $e) {
            $this->addError('modal', $e->getMessage());
        }
    }

    public function toggle(CustomerCore $core, string $id): void
    {
        $j = collect($this->jobs)->firstWhere('id', $id);
        if (! $j) {
            return;
        }
        try {
            $core->call('acron.update', ['id' => $id, 'enabled' => ! $j['enabled']], timeout: 30);
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function runNow(CustomerCore $core, string $id): void
    {
        try {
            $core->call('acron.run', ['id' => $id], timeout: 30);
            $this->dispatch('toast', type: 'ok', message: __('Görev başlatıldı; çıktısı logs/cron.log dosyasına yazılır.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function doDelete(CustomerCore $core): void // "delete" CSP ayrıştırıcısında anahtar sözcük (#108)
    {
        try {
            $core->call('acron.remove', ['id' => $this->editing], timeout: 30);
            $this->dispatch('toast', type: 'ok', message: __('Görev silindi.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->modal = null;
        $this->load($core);
    }

    private function phpBin(): string
    {
        return 'php'.str_replace('.', '', (string) auth('customer')->user()->php);
    }

    public function render()
    {
        $me = auth('customer')->user();

        return view('livewire.customer.cron', ['php' => $this->phpBin(), 'home' => '/home/'.$me->username,
            'canFiles' => (bool) Features::effective($me, 'file_manager'),
            'desc' => \App\Support\CronText::describe($this->schedule), 'nextRuns' => $this->modal ? \App\Support\CronText::next($this->schedule, 3) : []])->title(__('Zamanlanmış görevler'));
    }
}
