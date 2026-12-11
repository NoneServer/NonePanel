<?php

namespace App\Livewire\Customer;

use App\Services\CustomerCore;
use App\Services\Features;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Müşteri paneli genel bakış (karar #89). */
#[Layout('layouts::user')]
class Dashboard extends Component
{
    public array $acc = [];
    public array $dbs = [];
    public ?string $error = null;

    public function mount(CustomerCore $core): void
    {
        try {
            $this->acc = $core->account();
            $this->dbs = $core->call('db.list', timeout: 30)['databases'] ?? [];
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render()
    {
        $me = auth('customer')->user()->load('package');

        return view('livewire.customer.dashboard', [
            'me' => $me,
            'dbLimit' => (int) Features::effective($me, 'databases'),
            'domainLimit' => (int) Features::effective($me, 'domains'),
            'subLimit' => (int) Features::effective($me, 'subdomains'),
        ])->title(__('Genel bakış'));
    }
}
