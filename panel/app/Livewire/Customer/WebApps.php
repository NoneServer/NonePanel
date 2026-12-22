<?php

namespace App\Livewire\Customer;

use App\Livewire\WebApps\Index as RootWebApps;
use App\Services\Features;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;

/** Müşteri paneli uygulama kurulumu (karar #149): yalnızca kendi hesabı (CustomerCore zorlar), paket özelliği webapps */
#[Layout('layouts::user')]
class WebApps extends RootWebApps
{
    public function mount(NoneCore $core): void
    {
        $this->account = (string) auth('customer')->user()->username;
        $this->accounts = [$this->account];
        $this->load($core);
    }

    protected function allowed(): bool
    {
        return (bool) Features::effective(auth('customer')->user(), 'webapps');
    }

    protected function defaultMail(): string
    {
        return (string) (auth('customer')->user()->email ?? '');
    }

    /** Her kurulum bir veritabanı açar: paketin veritabanı sınırı (MySQL + PostgreSQL toplamı, karar #113) */
    protected function checkLimits(NoneCore $core): ?string
    {
        if (! $this->allowed()) {
            return __('Bu özellik paketinde yok; hizmet sağlayıcınla görüş.');
        }
        $limit = (int) Features::effective(auth('customer')->user(), 'databases');
        if ($limit === -1) {
            return null;
        }
        $count = 0;
        try {
            $count += count($core->call('db.list')['databases'] ?? []);
            $count += count($core->call('pg.list')['databases'] ?? []);
        } catch (NoneCoreException) {
        }
        if ($count >= $limit) {
            return __('Uygulama bir veritabanı açar; veritabanı sınırın dolu (:count/:limit). Daha fazlası için hizmet sağlayıcınla görüş.', ['count' => $count, 'limit' => $limit]);
        }

        return null;
    }

    public function render()
    {
        return view('livewire.webapps.index', ['customer' => true, 'canInstall' => $this->allowed()])->title(__('Uygulama kurulumu'));
    }
}
