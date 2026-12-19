<?php

namespace App\Livewire\Customer;

use App\Services\CustomerCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Ziyaretçi istatistikleri (karar #128): NoneCore'un site günlüklerinden çıkardığı günlük özetler. */
#[Layout('layouts::user')]
class Stats extends Component
{
    #[Url(as: 'site')]
    public string $host = '';

    #[Url(as: 'gun')]
    public int $days = 30;

    #[Url(as: 'olcu')]
    public string $metric = 'visitors'; // visitors | pages | bytes

    public array $data = [];
    public ?string $error = null;

    public function mount(CustomerCore $core): void
    {
        $this->load($core);
    }

    public function updated($prop): void
    {
        if (in_array($prop, ['host', 'days'], true)) {
            $this->load(app(CustomerCore::class));
        }
    }

    public function setDays(int $d, CustomerCore $core): void
    {
        $this->days = in_array($d, [1, 7, 30, 90, 365], true) ? $d : 30;
        $this->load($core);
    }

    public function setMetric(string $m): void
    {
        $this->metric = in_array($m, ['visitors', 'pages', 'bytes'], true) ? $m : 'visitors';
    }

    public function load(CustomerCore $core): void
    {
        if (! in_array($this->days, [1, 7, 30, 90, 365], true)) {
            $this->days = 30;
        }
        try {
            $this->data = $core->call('stats.site', ['host' => $this->host, 'days' => $this->days], timeout: 120);
            if ($this->host !== '' && ! in_array($this->host, $this->data['sites'] ?? [], true)) {
                $this->host = '';
            }
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render()
    {
        return view('livewire.customer.stats')->title(__('Ziyaretçi istatistikleri'));
    }
}
