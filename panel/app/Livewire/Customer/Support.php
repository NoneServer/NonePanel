<?php

namespace App\Livewire\Customer;

use App\Models\SupportTicket;
use App\Services\Broker;
use App\Services\BrokerException;
use App\Services\CustomerCore;
use App\Services\NoneCoreException;
use App\Services\Support as Desk;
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

    // talepler aracıda (karar #158): müşteri süreci destek tablolarına erişemez; yalnızca belirteçteki hesabın talepleri
    private array $loaded = [];

    protected function load(bool $seen = false): ?array
    {
        if (! $this->tid) {
            return null;
        }
        $k = $this->tid.($seen ? 's' : '');
        if (! array_key_exists($k, $this->loaded)) {
            try {
                $this->loaded[$k] = Broker::call('support.get', ['id' => $this->tid, 'seen' => $seen], 15);
            } catch (NoneCoreException) {
                $this->loaded[$k] = null;
            }
        }

        return $this->loaded[$k];
    }

    protected function ticket(): ?SupportTicket
    {
        $r = $this->load();

        return $r ? (new SupportTicket)->newFromBuilder($r['ticket']) : null;
    }

    /** Livewire geçici dosyaları → aracıya base64 (aracı türü ve boyutu yeniden denetler) */
    private function pack(array $files): array
    {
        return array_values(array_map(fn ($f) => ['name' => $f->getClientOriginalName(), 'data' => base64_encode((string) file_get_contents($f->getRealPath()))],
            array_filter($files, fn ($f) => $f instanceof \Illuminate\Http\UploadedFile)));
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
        try {
            $r = Broker::call('support.create', ['subject' => trim($this->subject), 'category' => $this->category, 'priority' => $this->priority,
                'domain' => $this->domain, 'body' => trim($this->body), 'files' => $this->pack($this->files)], 60);
        } catch (BrokerException $e) {
            if (! $e->toComponent($this)) {
                $this->addError('files', $e->getMessage());
            }

            return;
        } catch (NoneCoreException $e) {
            $this->addError('files', $e->getMessage());

            return;
        }
        $this->creating = false;
        $this->reset('subject', 'body', 'files', 'domain');
        $this->tid = (int) $r['id'];
        $this->loaded = [];
        $this->dispatch('toast', type: 'ok', message: __('Talebin iletildi (:no). Yanıt gelince e-postayla da haber verilir.', ['no' => $r['number']]));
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
        try {
            $r = Broker::call('support.reply', ['id' => $t->id, 'body' => trim($this->reply), 'files' => $this->pack($this->replyFiles)], 60);
        } catch (BrokerException $e) {
            if (! $e->toComponent($this, ['body' => 'reply'])) {
                $this->addError('replyFiles', $e->getMessage());
            }

            return;
        } catch (NoneCoreException $e) {
            $this->addError('replyFiles', $e->getMessage());

            return;
        }
        $wasClosed = (bool) ($r['reopened'] ?? false);
        $this->loaded = [];
        $this->reset('reply', 'replyFiles');
        $this->dispatch('toast', type: 'ok', message: $wasClosed ? __('Talep yeniden açıldı ve mesajın iletildi.') : __('Mesajın iletildi.'));
    }

    public function close(): void
    {
        if ($t = $this->ticket()) {
            Broker::call('support.close', ['id' => $t->id], 15);
            $this->loaded = [];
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
        $l = Broker::call('support.list', ['filter' => $this->filter], 15);
        $r = $this->load(true); // açık talep okundu sayılır: menüdeki sayaç söner

        return view('livewire.support.customer', [
            'list' => collect($l['list'] ?? [])->map(fn ($x) => (new SupportTicket)->newFromBuilder($x)),
            'counts' => $l['counts'] ?? ['active' => 0, 'closed' => 0],
            't' => $r ? (new SupportTicket)->newFromBuilder($r['ticket']) : null,
            'messages' => collect($r['messages'] ?? [])->map(fn ($m) => (new \App\Models\SupportMessage)->newFromBuilder($m)),
        ])->title(__('Destek'));
    }
}
