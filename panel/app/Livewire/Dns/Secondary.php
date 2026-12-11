<?php

namespace App\Livewire\Dns;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** İkincil DNS: bölgelerin başka bir DNS sunucusuna aktarılması (karar #82). */
#[Layout('layouts::app')]
class Secondary extends Component
{
    public array $servers = [];
    public array $status = [];
    public ?string $error = null;

    public function mount(NoneCore $core): void
    {
        try {
            $this->status = $core->call('dns.status', timeout: 30);
            $this->servers = array_map(fn ($s) => ['ip' => $s['ip'], 'note' => $s['note'] ?? ''], $this->status['settings']['secondaries'] ?? []);
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function add(): void
    {
        if (count($this->servers) < 6) {
            $this->servers[] = ['ip' => '', 'note' => ''];
        }
    }

    public function remove(int $i): void
    {
        array_splice($this->servers, $i, 1);
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        $list = array_values(array_filter(array_map(fn ($s) => ['ip' => trim($s['ip']), 'note' => trim($s['note'])], $this->servers), fn ($s) => $s['ip'] !== ''));
        try {
            $r = $core->call('dns.secondary.set', ['servers' => $list], timeout: 180);
            $this->servers = $list;
            if ($r['failed'] ?? []) {
                $this->addError('save', __('Bazı bölgelere uygulanamadı: :l', ['l' => implode('; ', $r['failed'])]));
            } else {
                $this->dispatch('toast', type: 'ok', message: $list
                    ? __(':n bölge ikincil sunuculara açıldı ve bildirim gönderildi.', ['n' => $r['zones']])
                    : __('İkincil DNS kapatıldı; bölge aktarımı izinleri kaldırıldı.'));
            }
        } catch (NoneCoreException $e) {
            $this->addError('save', $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.dns.secondary', ['serverIp' => $this->status['server_ip'] ?? ''])->title(__('İkincil DNS'));
    }
}
