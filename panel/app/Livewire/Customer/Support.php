<?php

namespace App\Livewire\Customer;

use App\Models\SupportTicket;
use App\Services\CustomerCore;
use App\Services\NoneCoreException;
use App\Services\Support as Desk;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Müşterinin destek talepleri (karar #116): yalnızca kendi hesabının talepleri; iç notlar hiçbir zaman yüklenmez */
#[Layout('layouts::user')]
class Support extends Component
{
    use WithFileUploads;

    #[Url(as: 'talep', except: 0)]
    public int $tid = 0;

    #[Url(as: 'durum', except: 'active')]
    public string $filter = 'active'; // active | closed | all

    public bool $creating = false;
    public string $subject = '';
    public string $category = 'technical';
    public string $priority = 'normal';
    public string $domain = '';
    public string $body = '';
    public array $files = [];

    public string $reply = '';
    public array $replyFiles = [];
    public array $domains = [];

    public function mount(CustomerCore $core): void
    {
        try {
            $acc = $core->call('domain.list', timeout: 30)['accounts'] ?? [];
            foreach ($acc as $a) {
                foreach ($a['domains'] ?? [] as $d) {
                    $this->domains[] = (string) ($d['name'] ?? '');
                }
            }
            $this->domains = array_values(array_unique(array_filter($this->domains)));
        } catch (NoneCoreException) {
        }
        if ($this->tid && ! $this->ticket()) {
            $this->tid = 0;
        }
    }

    protected function me()
    {
        return auth('customer')->user();
    }

    protected function ticket(): ?SupportTicket
    {
        return $this->tid ? SupportTicket::where('account_id', $this->me()->id)->find($this->tid) : null;
    }

    public function startNew(): void
    {
        $this->resetErrorBag();
        $this->reset('subject', 'body', 'files', 'domain');
        $this->category = 'technical';
        $this->priority = 'normal';
        $this->tid = 0;
        $this->creating = true;
    }

    public function create(): void
    {
        $this->resetErrorBag();
        $this->validate([
            'subject' => ['required', 'string', 'min:4', 'max:150'],
            'category' => ['required', 'in:'.implode(',', array_keys(SupportTicket::CATEGORIES))],
            'priority' => ['required', 'in:'.implode(',', array_keys(SupportTicket::PRIORITIES))],
            'domain' => ['nullable', 'in:'.implode(',', $this->domains)],
            'body' => ['required', 'string', 'min:10', 'max:10000'],
        ] + Desk::fileRules(), [], ['subject' => __('konu'), 'body' => __('mesaj'), 'files.*' => __('ek')]);
        $key = 'support-new:'.$this->me()->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('subject', __('Çok fazla yeni talep: bir saat içinde en fazla 5. Var olan talebine yazabilirsin.'));

            return;
        }
        try {
            $t = Desk::open($this->me(), ['subject' => trim($this->subject), 'category' => $this->category, 'priority' => $this->priority,
                'domain' => $this->domain, 'body' => trim($this->body)], $this->files);
        } catch (\InvalidArgumentException $e) {
            $this->addError('files', $e->getMessage());

            return;
        }
        RateLimiter::hit($key, 3600);
        $this->creating = false;
        $this->reset('subject', 'body', 'files', 'domain');
        $this->tid = $t->id;
        $this->dispatch('toast', type: 'ok', message: __('Talebin iletildi (:no). Yanıt gelince e-postayla da haber verilir.', ['no' => $t->number()]));
    }

    public function open(int $id): void
    {
        $this->creating = false;
        $this->tid = $id;
        if (! $this->ticket()) {
            $this->tid = 0;
        }
        $this->reset('reply', 'replyFiles');
        $this->resetErrorBag();
    }

    public function back(): void
    {
        $this->tid = 0;
        $this->creating = false;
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
        $key = 'support-reply:'.$this->me()->id;
        if (RateLimiter::tooManyAttempts($key, 20)) {
            $this->addError('reply', __('Çok hızlı; birkaç dakika sonra tekrar dene.'));

            return;
        }
        $wasClosed = $t->status === 'closed';
        try {
            Desk::reply($t, 'customer', $this->me()->id, $this->me()->username, trim($this->reply), $this->replyFiles);
        } catch (\InvalidArgumentException $e) {
            $this->addError('replyFiles', $e->getMessage());

            return;
        }
        RateLimiter::hit($key, 600);
        $this->reset('reply', 'replyFiles');
        $this->dispatch('toast', type: 'ok', message: $wasClosed ? __('Talep yeniden açıldı ve mesajın iletildi.') : __('Mesajın iletildi.'));
    }

    public function close(): void
    {
        if ($t = $this->ticket()) {
            Desk::setStatus($t, 'closed', 'customer', $this->me()->username);
            $this->dispatch('toast', type: 'ok', message: __('Talep kapatıldı. Yeniden yazarsan açılır.'));
        }
    }

    public function removeFile(string $prop, int $i): void
    {
        if (in_array($prop, ['files', 'replyFiles'], true)) {
            $a = $this->{$prop};
            unset($a[$i]);
            $this->{$prop} = array_values($a);
        }
    }

    public function render()
    {
        $q = SupportTicket::where('account_id', $this->me()->id);
        $list = (clone $q)->when($this->filter === 'active', fn ($x) => $x->where('status', '!=', 'closed'))
            ->when($this->filter === 'closed', fn ($x) => $x->where('status', 'closed'))
            ->orderByRaw("status = 'closed'")->orderByDesc('last_reply_at')->limit(100)->get();
        $t = $this->ticket();
        if ($t && $t->isUnreadByCustomer()) {
            // okundu: menüdeki sayaç söner (updated_at'e dokunulmaz)
            SupportTicket::whereKey($t->id)->toBase()->update(['customer_seen_at' => now()]);
            $t->customer_seen_at = now();
        }

        return view('livewire.support.customer', [
            'list' => $list,
            'counts' => ['active' => (clone $q)->where('status', '!=', 'closed')->count(), 'closed' => (clone $q)->where('status', 'closed')->count()],
            't' => $t,
            'messages' => $t ? $t->publicMessages()->get() : collect(),
        ])->title(__('Destek'));
    }
}
