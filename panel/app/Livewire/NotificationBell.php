<?php

namespace App\Livewire;

use Livewire\Component;

/** Üst çubuktaki zil: okunmamış sayısı ve son bildirimler (30 sn'de bir yenilenir) */
class NotificationBell extends Component
{
    public bool $mobile = false;

    public function open(string $id): void
    {
        $n = auth()->user()->notifications()->find($id);
        if (! $n) {
            return;
        }
        $n->markAsRead();
        if ($url = \App\Services\Alerts::local($n->data['url'] ?? null)) {
            $this->redirect($url, navigate: true);
        }
    }

    public function readAll(): void
    {
        auth()->user()->unreadNotifications->markAsRead();
    }

    public function render()
    {
        $u = auth()->user();

        return view('livewire.notification-bell', [
            'unread' => $u->unreadNotifications()->count(),
            'latest' => $u->notifications()->latest()->limit(8)->get(),
        ]);
    }
}
