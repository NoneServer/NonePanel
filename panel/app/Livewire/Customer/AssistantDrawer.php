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
        // son 12 saatteki sohbet (aracıdan, karar #158)
        $last = $this->enabled() ? $this->listConversations()->first() : null;
        $this->cid = $last && $last->updated_at && $last->updated_at->greaterThan(now()->subHours(12)) ? (int) $last->id : 0;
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
