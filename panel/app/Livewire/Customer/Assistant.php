<?php

namespace App\Livewire\Customer;

use App\Ai\Assistant as Engine;
use App\Ai\Tools;
use App\Livewire\Ai\Index as RootAssistant;
use App\Services\Features;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;

/**
 * Müşteri paneli asistanı (karar #114): müşteri kendi anahtarını getirir (BYOK, karar #7), yalnızca kendi hesabı.
 * Araçlar CustomerCore izin listesinden ve paket özelliklerinden süzülür; paket özelliği ai_assistant.
 */
#[Layout('layouts::user')]
class Assistant extends RootAssistant
{
    protected function scope(): string
    {
        return Tools::CUSTOMER;
    }

    protected function owner(): array
    {
        return ['customer', (int) auth('customer')->id()];
    }

    protected function enabled(): bool
    {
        return (bool) Features::effective(auth('customer')->user(), 'ai_assistant');
    }

    protected function loadSettings(): ?array
    {
        return $this->enabled() ? Engine::settings(Tools::CUSTOMER, auth('customer')->user()) : null;
    }

    protected function storeSettings(?array $packed): void
    {
        $a = auth('customer')->user();
        $a->ai = $packed ? json_encode($packed) : null;
        $a->save();
    }

    protected function context(NoneCore $core): string
    {
        $me = auth('customer')->user();

        return Cache::remember('ai.ctx.u.'.$me->id, 60, function () use ($core, $me) {
            try {
                $acc = $core->call('domain.list', timeout: 30)['accounts'] ?? [];
                $hosts = collect($acc)->flatMap(fn ($a) => $a['domains'] ?? [])->map(fn ($d) => ($d['name'] ?? '').' ('.($d['kind'] ?? '').')')->implode(', ');

                return "Context: the user's hosting account is \"{$me->username}\". Sites: {$hosts}.";
            } catch (NoneCoreException) {
                return "Context: the user's hosting account is \"{$me->username}\".";
            }
        });
    }

    public function openSettings(): void
    {
        if ($this->enabled()) {
            parent::openSettings();
        }
    }

    protected function suggestions(): array
    {
        return [
            __('Sitem neden hata veriyor? Günlüklere bakar mısın?'),
            __('SSL sertifikalarım ne durumda?'),
            __('PHP hata günlüğünde son hatalar neler?'),
            __('Virüs taramasında bir şey bulundu mu?'),
        ];
    }

    protected function viewData(): array
    {
        return parent::viewData() + ['disabled' => ! $this->enabled()];
    }

    public function render()
    {
        return view('livewire.ai.index', $this->viewData())->title(__('Asistan'));
    }
}
