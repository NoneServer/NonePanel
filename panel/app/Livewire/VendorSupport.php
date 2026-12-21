<?php

namespace App\Livewire;

use App\Models\VendorTicket;
use App\Services\NoneCore;
use App\Services\VendorSupport as VS;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** NonePanel ürün desteği (karar #145): bu kurulumun yöneticisi → NonePanel sahibi */
#[Layout('layouts::app')]
class VendorSupport extends Component
{
    #[Url(as: 'talep', except: 0)]
    public int $ticket = 0;

    public bool $composing = false;
    public string $subject = '';
    public string $category = 'question';
    public string $message = '';
    public string $email = '';
    public string $name = '';
    public string $reply = '';
    public bool $confirmClose = false;
    public ?array $preview = null;

    public function mount(): void
    {
        $u = auth()->user();
        $this->email = (string) ($u->email ?? '');
        $this->name = (string) ($u->name ?? '');
        if ($this->ticket && ($t = VendorTicket::find($this->ticket))) {
            $this->refresh($t, quiet: true);
        }
    }

    public function compose(NoneCore $core): void
    {
        $this->resetErrorBag();
        $this->composing = true;
        $this->ticket = 0;
        $this->preview = VS::systemInfo($core);
    }

    public function send(NoneCore $core): void
    {
        $this->validate([
            'subject' => ['required', 'string', 'min:4', 'max:150'],
            'category' => ['required', 'in:'.implode(',', array_keys(VS::CATEGORIES))],
            'message' => ['required', 'string', 'min:10', 'max:10000'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'name' => ['nullable', 'string', 'max:80'],
        ], [], ['subject' => __('konu'), 'message' => __('mesaj'), 'email' => __('e-posta')]);
        try {
            $t = VS::open($core, trim($this->subject), $this->category, trim($this->message), trim($this->email), trim($this->name), auth()->id());
        } catch (\RuntimeException $e) {
            $this->addError('message', $e->getMessage());

            return;
        }
        $this->reset('subject', 'message', 'composing', 'preview');
        $this->ticket = $t->id;
        $this->dispatch('toast', type: 'ok', message: __('Mesajın NonePanel ekibine iletildi. Yanıt gelince burada ve bildirimlerde görünür.'));
    }

    public function open(int $id): void
    {
        $this->composing = false;
        $this->ticket = $id;
        if ($t = VendorTicket::find($id)) {
            $this->refresh($t, quiet: true);
        }
    }

    private function refresh(VendorTicket $t, bool $quiet = false): void
    {
        try {
            VS::sync($t);
        } catch (\RuntimeException $e) {
            if (! $quiet) {
                $this->dispatch('toast', type: 'error', message: $e->getMessage());
            }
        }
        if ($t->unread) {
            $t->update(['unread' => false]);
        }
    }

    public function check(): void
    {
        if ($t = VendorTicket::find($this->ticket)) {
            $this->refresh($t);
        }
    }

    public function sendReply(): void
    {
        $t = VendorTicket::find($this->ticket);
        if (! $t) {
            return;
        }
        $this->validate(['reply' => ['required', 'string', 'max:10000']], [], ['reply' => __('mesaj')]);
        try {
            VS::reply($t, trim($this->reply));
            $this->reset('reply');
            $this->dispatch('toast', type: 'ok', message: __('Yanıtın iletildi.'));
        } catch (\RuntimeException $e) {
            $this->addError('reply', $e->getMessage());
        }
    }

    public function closeTicket(): void
    {
        $this->confirmClose = false;
        if ($t = VendorTicket::find($this->ticket)) {
            try {
                VS::close($t);
                $this->dispatch('toast', type: 'ok', message: __('Talep kapatıldı.'));
            } catch (\RuntimeException $e) {
                $this->dispatch('toast', type: 'error', message: $e->getMessage());
            }
        }
    }

    public function render()
    {
        return view('livewire.vendor-support', [
            'tickets' => VendorTicket::orderByDesc('updated_at')->limit(100)->get(),
            'current' => $this->ticket ? VendorTicket::find($this->ticket) : null,
            'cats' => VS::CATEGORIES,
        ])->title(__('NonePanel desteği'));
    }
}
