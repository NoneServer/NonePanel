<?php

namespace App\Livewire;

use App\Services\MenuOrder;
use Livewire\Component;

/** Menü sırası düzenleyicisi (karar #134). scope: root (yöneticinin kendi menüsü), customer (müşterinin kendi menüsü), customer_default (yönetici: müşteri varsayılanı) */
class MenuOrderEditor extends Component
{
    public string $scope = 'root';

    public function mount(string $scope = 'root'): void
    {
        $allowed = $this instanceof Customer\MenuOrderEditor ? ['customer'] : ['root', 'customer_default'];
        abort_unless(in_array($scope, $allowed, true), 404);
        $this->authorizeScope($scope);
        $this->scope = $scope;
    }

    private function authorizeScope(string $scope): void
    {
        $ok = $scope === 'customer' ? auth('customer')->check() : auth('web')->check();
        abort_unless($ok, 403);
    }

    private function ownerId(): ?int
    {
        return match ($this->scope) {
            'root' => auth('web')->id(),
            'customer' => auth('customer')->id(),
            default => null,
        };
    }

    private function base(): array
    {
        return $this->scope === 'root' ? config('menu') : config('menu-user');
    }

    private function current(): array
    {
        $order = MenuOrder::get($this->scope, $this->ownerId());
        if ($order === null && $this->scope === 'customer') {
            $order = MenuOrder::get('customer_default');
        }

        return MenuOrder::apply($this->base(), $order);
    }

    public function save(mixed $order): void
    {
        $this->authorizeScope($this->scope);
        $clean = MenuOrder::clean($this->base(), $order);
        if ($clean === null) {
            return;
        }
        MenuOrder::put($this->scope, $this->ownerId(), $clean);
        $this->dispatch('toast', type: 'ok', message: __('Menü sırası kaydedildi. Sayfayı yenilediğinde menü yeni sırayla görünür.'));
        $this->dispatch('np-menu-saved');
    }

    public function resetOrder(): void
    {
        $this->authorizeScope($this->scope);
        MenuOrder::put($this->scope, $this->ownerId(), null);
        $this->dispatch('toast', type: 'ok', message: $this->scope === 'customer'
            ? __('Menü, sunucu yöneticisinin belirlediği sıraya döndü.')
            : __('Menü varsayılan sıraya döndü.'));
        $this->dispatch('np-menu-reset', items: MenuOrder::editable($this->current()));
    }

    public function render()
    {
        return view('livewire.menu-order-editor', [
            'items' => MenuOrder::editable($this->current()),
            'custom' => MenuOrder::get($this->scope, $this->ownerId()) !== null,
        ]);
    }
}
