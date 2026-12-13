<?php

namespace App\Livewire\Support;

use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Support as Desk;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Destek talepleri — yönetici (karar #116): tüm hesapların talepleri, yanıt, iç not, durum/öncelik/atama */
#[Layout('layouts::app')]
class Index extends Component
{
    use WithFileUploads;

    #[Url(as: 'talep', except: 0)]
    public int $tid = 0;

    #[Url(as: 'durum', except: 'open')]
    public string $filter = 'open'; // open | answered | closed | all

    #[Url(as: 'ara', except: '')]
    public string $search = '';

    public string $reply = '';
    public bool $internal = false;
    public array $replyFiles = [];

    public function mount(): void
    {
        if ($this->tid && ! SupportTicket::find($this->tid)) {
            $this->tid = 0;
        }
    }

    protected function ticket(): ?SupportTicket
    {
        return $this->tid ? SupportTicket::with('account')->find($this->tid) : null;
    }

    public function open(int $id): void
    {
        $this->tid = $id;
        $this->reset('reply', 'replyFiles', 'internal');
        $this->resetErrorBag();
    }

    public function back(): void
    {
        $this->tid = 0;
    }

    public function send(): void
    {
        $t = $this->ticket();
        if (! $t) {
            return;
        }
        $this->resetErrorBag();
        $this->validate(['reply' => ['required', 'string', 'min:2', 'max:10000'], 'replyFiles' => ['array', 'max:'.Desk::MAX_FILES],
            'replyFiles.*' => Desk::fileRules()['files.*']], [], ['reply' => __('mesaj'), 'replyFiles.*' => __('ek')]);
        $u = auth()->user();
        try {
            Desk::reply($t, 'admin', $u->id, $u->name ?: $u->email, trim($this->reply), $this->replyFiles, $this->internal);
        } catch (\InvalidArgumentException $e) {
            $this->addError('replyFiles', $e->getMessage());

            return;
        }
        if (! $t->assigned_to && ! $this->internal) {
            $t->update(['assigned_to' => $u->id]);
        }
        $msg = $this->internal ? __('İç not eklendi (müşteri görmez).') : __('Yanıt gönderildi; müşteriye e-posta ile bildirildi.');
        $this->reset('reply', 'replyFiles', 'internal');
        $this->dispatch('toast', type: 'ok', message: $msg);
    }

    public function setStatus(string $status): void
    {
        if ($t = $this->ticket()) {
            $u = auth()->user();
            Desk::setStatus($t, $status, 'admin', $u->name ?: $u->email);
        }
    }

    public function setPriority(string $p): void
    {
        if (($t = $this->ticket()) && isset(SupportTicket::PRIORITIES[$p])) {
            $t->update(['priority' => $p]);
        }
    }

    public function assign(int $userId): void
    {
        if ($t = $this->ticket()) {
            $t->update(['assigned_to' => $userId > 0 && User::whereKey($userId)->exists() ? $userId : null]);
        }
    }

    public function removeFile(string $prop, int $i): void
    {
        if ($prop !== 'replyFiles') {
            return;
        }
        $a = $this->replyFiles;
        unset($a[$i]);
        $this->replyFiles = array_values($a);
    }

    public function render()
    {
        $q = SupportTicket::with('account:id,username,domain', 'assignee:id,name,email')
            ->when($this->filter !== 'all', fn ($x) => $x->where('status', $this->filter))
            ->when(trim($this->search) !== '', function ($x) {
                $s = '%'.addcslashes(trim($this->search), '%_\\').'%';
                $x->where(fn ($w) => $w->where('subject', 'like', $s)->orWhere('domain', 'like', $s)
                    ->orWhereHas('account', fn ($a) => $a->where('username', 'like', $s)->orWhere('domain', 'like', $s))
                    ->orWhere('id', (int) ltrim(trim($this->search), '#0') ?: -1));
            })
            ->orderByRaw("CASE priority WHEN 'high' THEN 0 WHEN 'normal' THEN 1 ELSE 2 END")->orderBy('last_reply_at', $this->filter === 'open' ? 'asc' : 'desc')
            ->limit(200);
        $t = $this->ticket();

        return view('livewire.support.admin', [
            'list' => $q->get(),
            'counts' => SupportTicket::selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status')->all(),
            't' => $t,
            'messages' => $t ? $t->messages()->get() : collect(),
            'admins' => User::orderBy('name')->get(['id', 'name', 'email']),
            'others' => $t ? SupportTicket::where('account_id', $t->account_id)->whereKeyNot($t->id)->latest('id')->limit(5)->get(['id', 'subject', 'status', 'created_at']) : collect(),
        ])->title(__('Destek talepleri'));
    }
}
