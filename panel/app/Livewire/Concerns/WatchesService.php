<?php

namespace App\Livewire\Concerns;

use App\Services\NoneCore;
use App\Services\NoneCoreException;

/**
 * nginx / PHP-FPM / NoneCore işlemleri arka planda yapılır (karar #117): bileşen servisi birkaç saniye izler ve
 * gerçek sonucu bildirir. Görünüm $watch doluyken wire:poll.2s="watchTick" çalıştırır.
 */
trait WatchesService
{
    public ?array $watch = null; // unit, action, title, pid (önceki), until

    protected function startWatch(string $unit, string $action, string $title): void
    {
        $before = collect($this->services ?? [])->firstWhere('unit', $unit);
        $this->watch = ['unit' => $unit, 'action' => $action, 'title' => $title, 'pid' => (int) ($before['pid'] ?? 0), 'until' => time() + 40, 'since' => time()];
        $this->dispatch('toast', type: 'info', message: __(':s: işlem başladı, sonucu birkaç saniye içinde bildireceğim…', ['s' => __($title)]));
    }

    public function watchTick(NoneCore $core): void
    {
        $w = $this->watch;
        if (! $w) {
            return;
        }
        try {
            $list = $core->call('service.list', timeout: 15);
        } catch (NoneCoreException) {
            return; // NoneCore kendini yeniden başlatıyor olabilir
        }
        $this->afterWatchList($list);
        $s = collect($list)->firstWhere('unit', $w['unit']);
        if (! $s) {
            $this->watch = null;

            return;
        }
        $state = $s['state'] ?? '';
        $done = match ($w['action']) {
            'stop' => $state === 'inactive' || $state === 'failed',
            'restart' => $state === 'active' && (int) $s['pid'] !== $w['pid'] && $w['pid'] !== 0 || ($state === 'active' && $w['pid'] === 0),
            'reload' => $state === 'active' && time() - $w['since'] >= 2,
            default => $state === 'active',
        };
        $label = __($w['title']);
        if ($state === 'failed') {
            $this->watch = null;
            $this->dispatch('toast', type: 'error', message: __(':s başlatılamadı. Ayrıntı için Sistem günlüklerine bak.', ['s' => $label]));
        } elseif ($done) {
            $this->watch = null;
            $this->dispatch('toast', type: 'ok', message: match ($w['action']) {
                'stop' => __(':s durduruldu.', ['s' => $label]),
                'reload' => __(':s yapılandırmayı yeniden yükledi.', ['s' => $label]),
                'start' => __(':s başlatıldı.', ['s' => $label]),
                default => __(':s yeniden başlatıldı.', ['s' => $label]),
            });
        } elseif (time() > $w['until']) {
            $this->watch = null;
            $this->dispatch('toast', type: 'error', message: __(':s 40 saniyede beklenen duruma gelmedi (şu an: :st). Sistem günlüklerine bak.', ['s' => $label, 'st' => $state]));
        }
    }

    /** İzleme sırasında gelen listeyle bileşenin kendi listesi güncellenir */
    protected function afterWatchList(array $list): void
    {
        $this->services = $list;
    }
}
