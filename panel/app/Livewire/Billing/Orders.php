<?php

namespace App\Livewire\Billing;

use App\Livewire\Concerns\VerifiesTwoFactor;
use App\Models\Account;
use App\Models\Order;
use App\Services\Billing;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Faturalama → Siparişler (0.1.7): havale onayı (2FA), tamamlanamayanı yeniden deneme, iptal, hesaba ödeme bağlantısı */
#[Layout('layouts::app')]
class Orders extends Component
{
    use VerifiesTwoFactor, WithPagination;

    #[Url(as: 'durum')]
    public string $status = '';

    #[Url(as: 'q')]
    public string $q = '';

    public ?int $viewing = null;

    public ?array $pending = null; // ['kind' => paid|retry|cancel, 'id' => …]

    public string $otp = '';

    // hesap için ödeme bağlantısı
    public bool $linkOpen = false;

    public string $linkAccount = '';

    public string $linkPeriod = 'monthly';

    public ?string $linkUrl = null;

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function updatingQ(): void
    {
        $this->resetPage();
    }

    public function ask(string $kind, int $id): void
    {
        abort_unless(in_array($kind, ['paid', 'retry', 'cancel'], true), 422);
        $this->resetErrorBag();
        $this->otp = '';
        $this->pending = ['kind' => $kind, 'id' => $id];
    }

    public function confirm(): void
    {
        $p = $this->pending;
        $o = $p ? Order::find($p['id']) : null;
        if (! $o) {
            $this->pending = null;

            return;
        }
        if ($p['kind'] === 'paid') {
            // elle ödeme onayı (havale): 2FA kodu ister; hesap hemen açılır
            if (! $this->verifyOtp($this->otp)) {
                return;
            }
            if (! $o->isOpen()) {
                $this->dispatch('toast', type: 'error', message: __('Sipariş ödeme beklemiyor.'));
            } else {
                Billing::markPaid($o, $o->method ?: 'bank', 'manual:'.auth()->user()->email, null, null);
                Log::info('sipariş elle ödendi olarak işaretlendi', ['order' => $o->number, 'by' => auth()->user()->email]);
                $o->refresh();
                $this->dispatch('toast', type: $o->status === 'completed' ? 'ok' : 'error', message: $o->status === 'completed' ? __(':n tamamlandı.', ['n' => $o->number]) : ($o->error ?: __('Tamamlanamadı.')));
            }
        } elseif ($p['kind'] === 'retry') {
            if ($o->status === 'paid') {
                Billing::fulfil($o);
                $o->refresh();
                $this->dispatch('toast', type: $o->status === 'completed' ? 'ok' : 'error', message: $o->status === 'completed' ? __(':n tamamlandı.', ['n' => $o->number]) : ($o->error ?: __('Tamamlanamadı.')));
            }
        } elseif ($p['kind'] === 'cancel' && $o->isOpen()) {
            $o->update(['status' => 'cancelled']);
            Log::info('sipariş iptal edildi', ['order' => $o->number, 'by' => auth()->user()->email]);
            $this->dispatch('toast', type: 'ok', message: __(':n iptal edildi.', ['n' => $o->number]));
        }
        $this->pending = null;
        $this->otp = '';
    }

    public function openLink(): void
    {
        $this->reset('linkAccount', 'linkUrl');
        $this->linkPeriod = 'monthly';
        $this->resetErrorBag();
        $this->linkOpen = true;
    }

    /** Bir hesap için süre uzatma siparişi ve ödeme bağlantısı (müşteriye iletmek için) */
    public function makeLink(): void
    {
        $this->validate(['linkAccount' => ['required', 'exists:accounts,username'], 'linkPeriod' => ['required', 'in:monthly,yearly']], [], ['linkAccount' => __('hesap')]);
        $a = Account::with('package')->where('username', $this->linkAccount)->first();
        if (! $a->package || Billing::price($a->package, $this->linkPeriod) === null || ! $a->package->for_sale) {
            $this->addError('linkAccount', __('Bu hesabın paketi bu dönem için satışta değil (Paketler → Satış).'));

            return;
        }
        if (! $a->email) {
            $this->addError('linkAccount', __('Hesapta e-posta adresi yok; önce hesabı düzenleyip e-posta ekle.'));

            return;
        }
        $last = Order::where('account_id', $a->id)->whereNotNull('paid_at')->latest('id')->first()?->customer ?? [];
        $c = array_merge(['name' => $a->domain, 'phone' => '', 'address' => '', 'city' => '', 'country' => 'Türkiye'], $last, ['email' => $a->email]);
        $o = Billing::createOrder('renew', $a->package, $this->linkPeriod, $c, $a->domain, $a, (string) request()->ip(), 'admin');
        \App\Services\BillingMail::orderCreated($o);
        $this->linkUrl = Billing::orderUrl($o);
    }

    public function render()
    {
        $q = Order::query()->with('account')->latest('id');
        if (array_key_exists($this->status, Order::STATUSES)) {
            $q->where('status', $this->status);
        }
        if (($t = trim($this->q)) !== '') {
            $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('domain', 'like', "%{$t}%")->orWhere('customer', 'like', '%'.str_replace(['%', '_'], '', $t).'%'));
        }

        return view('livewire.billing.orders', [
            'orders' => $q->paginate(25),
            'counts' => Order::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status'),
            'view' => $this->viewing ? Order::with('account')->find($this->viewing) : null,
            'enabled' => Billing::enabled(),
            'accounts' => Account::orderBy('domain')->pluck('domain', 'username'),
        ])->title(__('Siparişler'));
    }
}
