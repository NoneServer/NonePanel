<?php

namespace App\Livewire\Customer;

use App\Services\Broker;
use App\Services\BrokerException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Müşterinin ödemeleri (0.1.7): süre uzatma ve geçmiş siparişler. Siparişler aracıdan gelir; tutarlar yönetici
 * tarafında hesaplanır. Süresi dolduğu için askıdaki hesap da bu sayfaya girip ödeyebilir.
 */
#[Layout('layouts::user')]
class Payments extends Component
{
    public array $data = [];

    public ?string $error = null;

    public function mount(): void
    {
        $this->load();
    }

    public function load(): void
    {
        try {
            $this->data = Broker::call('billing.list', [], 20);
            $this->error = null;
        } catch (BrokerException|\App\Services\NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function renew(string $period)
    {
        if (! in_array($period, ['monthly', 'yearly'], true)) {
            return null;
        }
        try {
            $r = Broker::call('billing.renew', ['period' => $period], 30);

            return $this->redirect($r['url']);
        } catch (BrokerException|\App\Services\NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }

        return null;
    }

    public function render()
    {
        return view('livewire.customer.payments', ['me' => auth('customer')->user()])->title(__('Ödemeler'));
    }
}
