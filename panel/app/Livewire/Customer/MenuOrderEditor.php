<?php

namespace App\Livewire\Customer;

/** Müşteri portu yalnızca customer.* bileşenlerini çalıştırır (PanelGate); yalnızca "customer" kapsamı */
class MenuOrderEditor extends \App\Livewire\MenuOrderEditor
{
    public function mount(string $scope = 'customer'): void
    {
        parent::mount('customer');
    }
}
