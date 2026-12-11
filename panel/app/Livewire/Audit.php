<?php

namespace App\Livewire;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Audit kayıtları')]
class Audit extends Component
{
    #[Url(as: 'alan', except: '')]
    public string $area = '';

    #[Url(as: 'sonuc', except: '')]
    public string $result = '';

    #[Url(as: 'ara', except: '')]
    public string $q = '';

    public array $entries = [];
    public int $next = 0;
    public ?string $error = null;
    public ?string $open = null; // ayrıntısı açık kayıt

    public function mount(NoneCore $core): void
    {
        $this->search($core);
    }

    public function updated(string $prop): void
    {
        if (in_array($prop, ['area', 'result', 'q'], true)) {
            $this->search(app(NoneCore::class));
        }
    }

    public function search(NoneCore $core, bool $more = false): void
    {
        if (! $more) {
            $this->entries = [];
            $this->next = 0;
        }
        $area = array_key_exists($this->area, config('audit-ops.areas')) ? $this->area : '';
        try {
            $r = $core->call('audit.search', ['limit' => 50, 'before' => $more ? $this->next : 0, 'op' => $area,
                'result' => in_array($this->result, ['success', 'failure', 'rejected'], true) ? $this->result : '', 'q' => mb_substr(trim($this->q), 0, 100)], timeout: 30);
            $this->entries = array_merge($this->entries, $r['entries']);
            $this->next = (int) $r['next'];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function more(NoneCore $core): void
    {
        if ($this->next > 0) {
            $this->search($core, true);
        }
    }

    public function toggle(string $id): void
    {
        $this->open = $this->open === $id ? null : $id;
    }

    /** Parametrelerden kısa özet: hesap, alan adı, veritabanı, servis... */
    public static function summary(array $e): string
    {
        $p = $e['params'] ?? [];
        $parts = [];
        foreach (['username', 'domain', 'name', 'db', 'user', 'unit', 'action', 'address', 'version', 'extension', 'level', 'state', 'timezone', 'hostname'] as $k) {
            if (isset($p[$k]) && is_scalar($p[$k]) && $p[$k] !== '') {
                $parts[] = $p[$k] === true ? $k : (string) $p[$k];
            }
        }

        return mb_strimwidth(implode(' · ', array_unique($parts)), 0, 90, '…');
    }

    public function render()
    {
        return view('livewire.system.audit');
    }
}
