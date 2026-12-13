<?php

namespace App\Livewire\Customer;

use App\Livewire\Ai\Drawer as RootDrawer;
use App\Services\NoneCore;

/** Müşteri panelinde her sayfada açılan asistan (yalnızca kendi hesabı; paket özelliği ai_assistant) */
class AssistantDrawer extends Assistant
{
    public int $cid = 0;

    public function mount(): void
    {
        [$t, $id] = $this->owner();
        $this->cid = (int) \App\Models\AiConversation::ownedBy($t, $id)->where('updated_at', '>', now()->subHours(12))->latest('updated_at')->value('id');
        $this->working = $this->needsStep($this->conv());
    }

    protected function context(NoneCore $core): string
    {
        return parent::context($core).RootDrawer::pageContext();
    }

    public function render()
    {
        return view('livewire.ai.drawer', $this->viewData());
    }
}
