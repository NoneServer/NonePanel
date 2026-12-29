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

    private ?array $settingsMemo = null;

    private bool $settingsLoaded = false;

    /** Anahtar yönetici anahtarıyla şifreli saklanır; müşteri süreci aracıdan yalnızca kendi hesabınınkini alır (karar #158) */
    protected function loadSettings(): ?array
    {
        if (! $this->enabled()) {
            return null;
        }
        if (! $this->settingsLoaded) {
            $this->settingsMemo = \App\Services\Broker::call('ai.settings.get', [], 15)['settings'] ?? null;
            $this->settingsLoaded = true;
        }

        return $this->settingsMemo;
    }

    protected function storeSettings(?array $packed): void
    {
        // Engine::pack bu süreçte müşteri anahtarıyla şifreledi: aracıya düz gönderilir, aracı yönetici anahtarıyla şifreler
        if ($packed) {
            $packed['key'] = \Illuminate\Support\Facades\Crypt::decryptString($packed['key']);
        }
        \App\Services\Broker::call('ai.settings.set', ['settings' => $packed], 15);
        $this->settingsLoaded = false;
    }

    protected function pruneConversations(): void
    {
        // aracı listelerken 90 günden eskileri siler
    }

    protected function findConversation(int $cid): ?\App\Models\AiConversation
    {
        return \App\Models\BrokeredConversation::fromRaw(\App\Services\Broker::call('ai.conv.get', ['id' => $cid], 15)['conv'] ?? null);
    }

    protected function createConversation(): \App\Models\AiConversation
    {
        $c = new \App\Models\BrokeredConversation(['messages' => []]);
        $c->save();

        return $c;
    }

    protected function deleteConversation(int $cid): void
    {
        \App\Services\Broker::call('ai.conv.delete', ['id' => $cid], 15);
    }

    protected function listConversations()
    {
        return collect(\App\Services\Broker::call('ai.conv.list', [], 15)['list'] ?? [])->map(fn ($r) => \App\Models\BrokeredConversation::fromRaw($r));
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
