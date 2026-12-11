<?php

namespace App\Livewire\Server;

use App\Models\Account;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Sistem günlükleri')]
class Logs extends Component
{
    #[Url(as: 'birim', except: '')]
    public string $unit = '';

    #[Url(as: 'seviye', except: 6)]
    public int $priority = 6;

    #[Url(as: 'sure', except: '24h')]
    public string $since = '24h';

    #[Url(as: 'ara', except: '')]
    public string $q = '';

    public bool $live = false;
    public array $entries = [];
    public int $oldest = 0;
    public bool $more = false;
    public ?string $error = null;
    public array $units = [];

    public const LEVELS = [3 => 'Hata ve üstü', 4 => 'Uyarı ve üstü', 5 => 'Önemli bilgi', 6 => 'Bilgi', 7 => 'Tümü (hata ayıklama dahil)'];
    public const RANGES = ['15m' => '15 dk', '1h' => '1 saat', '24h' => '24 saat', '7d' => '7 gün'];

    public function mount(NoneCore $core): void
    {
        try {
            $svc = collect($core->call('service.list'))->where('installed', true);
            $this->units = [
                \App\Support\Locale::c('Genel', 'günlük') => ['' => __('Tüm sistem'), 'kernel' => __('Çekirdek (kernel)')],
                __('Servisler') => $svc->mapWithKeys(fn ($s) => [$s['unit'].'.service' => $s['title']])->all(),
                __('Hesapların PHP\'si') => Account::orderBy('username')->pluck('domain', 'username')
                    ->mapWithKeys(fn ($d, $u) => ["nonepanel-fpm@{$u}.service" => "{$d} ({$u})"])->all(),
            ];
        } catch (NoneCoreException $e) {
            $this->units = [\App\Support\Locale::c('Genel', 'günlük') => ['' => __('Tüm sistem'), 'kernel' => __('Çekirdek (kernel)')]];
        }
        $this->load($core);
    }

    public function updated($name): void
    {
        if (in_array($name, ['unit', 'priority', 'since', 'q'], true)) {
            $this->load(app(NoneCore::class));
        }
    }

    public function load(NoneCore $core, bool $append = false): void
    {
        if (! array_key_exists($this->since, self::RANGES)) {
            $this->since = '24h';
        }
        if (! array_key_exists($this->priority, self::LEVELS)) {
            $this->priority = 6;
        }
        $params = ['unit' => $this->unit, 'priority' => $this->priority, 'since' => $this->since, 'grep' => mb_substr(trim($this->q), 0, 100), 'limit' => 200];
        if ($append && $this->oldest) {
            $params['before'] = $this->oldest;
        }
        try {
            $r = $core->call('system.logs', $params, timeout: 30);
            $this->entries = $append ? [...$this->entries, ...$r['entries']] : $r['entries'];
            $this->oldest = $r['oldest'] ?? 0;
            $this->more = $r['more'] ?? false;
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
            $this->entries = [];
        }
    }

    public function older(NoneCore $core): void
    {
        $this->load($core, append: true);
    }

    public function render()
    {
        return view('livewire.server.logs');
    }
}
