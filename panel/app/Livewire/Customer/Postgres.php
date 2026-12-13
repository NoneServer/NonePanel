<?php

namespace App\Livewire\Customer;

use App\Livewire\Pg\Index as RootPg;
use App\Services\Features;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;

/**
 * Müşteri paneli PostgreSQL (karar #113): yalnızca kendi hesabı (CustomerCore zorlar), paket özelliği postgresql.
 * Veritabanı sınırı ("databases") MySQL ve PostgreSQL toplamına uygulanır.
 */
#[Layout('layouts::user')]
class Postgres extends RootPg
{
    public function mount(NoneCore $core): void
    {
        $this->account = (string) auth('customer')->user()->username;
        $this->accounts = [$this->account];
        $this->load($core);
    }

    protected function limitError(): ?string
    {
        $limit = (int) Features::effective(auth('customer')->user(), 'databases');
        if ($limit === -1) {
            return null;
        }
        $count = count($this->data['databases'] ?? []);
        try {
            $count += count(app(NoneCore::class)->call('db.list', timeout: 30)['databases'] ?? []);
        } catch (NoneCoreException) {
        }

        return $count >= $limit
            ? __('Veritabanı sınırın dolu (:count/:limit). Daha fazlası için hizmet sağlayıcınla görüş.', ['count' => $count, 'limit' => $limit])
            : null;
    }

    public function render()
    {
        return view('livewire.pg.index', ['customer' => true])->title(__('PostgreSQL'));
    }
}
