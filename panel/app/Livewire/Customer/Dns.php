<?php

namespace App\Livewire\Customer;

use App\Services\CustomerCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Müşterinin DNS bölgeleri (birincil ve ek alan adları). */
#[Layout('layouts::user')]
class Dns extends Component
{
    public array $zones = [];
    public ?string $error = null;

    public function mount(CustomerCore $core): void
    {
        try {
            foreach ($core->ownZones() as $z) {
                try {
                    $d = $core->call('dns.zone.get', ['zone' => $z], timeout: 30);
                    $this->zones[] = ['zone' => $z, 'records' => count($d['rrsets'] ?? []), 'exists' => true];
                } catch (NoneCoreException) {
                    $this->zones[] = ['zone' => $z, 'records' => 0, 'exists' => false];
                }
            }
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render()
    {
        return view('livewire.customer.dns')->title(__('DNS kayıtları'));
    }
}
