<?php

namespace App\Livewire;

use App\Models\Setting;
use App\Services\Alerts;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts::app')]
class Notifications extends Component
{
    use WithPagination;

    public string $tab = 'list'; // list | settings (rota belirler)

    #[Url(as: 'filtre', except: 'all')]
    public string $filter = 'all'; // all | unread

    // E-posta (SMTP) ayarları
    public array $mail = ['host' => '', 'port' => 587, 'encryption' => 'tls', 'username' => '', 'password' => '', 'from_address' => '', 'from_name' => 'NonePanel'];
    public bool $hasPassword = false;
    public array $mailEvents = [];
    public bool $customerExpiry = false;
    public bool $confirmClear = false;

    public function mount(): void
    {
        $this->tab = request()->routeIs('notifications.settings') ? 'settings' : 'list';
        $m = Setting::get('mail', []);
        $this->hasPassword = ! empty($m['password']);
        $this->mail = array_merge($this->mail, array_intersect_key($m, $this->mail), ['password' => '']);
        $on = Setting::get('notify.mail_events');
        $this->mailEvents = is_array($on) ? $on : array_keys(array_filter(Alerts::EVENTS, fn ($e) => $e[2]));
        $this->customerExpiry = (bool) Setting::get('notify.customer_expiry', false);
    }

    public function read(string $id): void
    {
        auth()->user()->notifications()->find($id)?->markAsRead();
    }

    public function readAll(): void
    {
        auth()->user()->unreadNotifications->markAsRead();
    }

    public function clearRead(): void
    {
        $n = auth()->user()->readNotifications()->where('created_at', '<', now()->subDays(30))->delete();
        $this->dispatch('toast', type: 'ok', message: $n ? __(':n eski bildirim silindi.', ['n' => $n]) : __('30 günden eski okunmuş bildirim yok.'));
    }

    /** Tüm bildirimleri siler (okunmamışlar dahil); onay penceresinden sonra */
    public function clearAll(): void
    {
        $this->confirmClear = false;
        $n = auth()->user()->notifications()->delete();
        $this->dispatch('toast', type: 'ok', message: $n ? __(':n bildirim silindi.', ['n' => $n]) : __('Silinecek bildirim yok.'));
    }

    public function saveMail(): void
    {
        $this->validate([
            'mail.host' => ['nullable', 'string', 'max:253', 'regex:/^[A-Za-z0-9.-]+$/'],
            'mail.port' => ['required_with:mail.host', 'nullable', 'integer', 'between:1,65535'],
            'mail.encryption' => ['in:tls,ssl,none'],
            'mail.username' => ['nullable', 'string', 'max:190'],
            'mail.password' => ['nullable', 'string', 'max:190'],
            'mail.from_address' => ['required_with:mail.host', 'nullable', 'email:rfc'],
            'mail.from_name' => ['nullable', 'string', 'max:100'],
        ], [], ['mail.host' => __('SMTP sunucusu'), 'mail.port' => __('port'), 'mail.from_address' => __('gönderen adresi')]);
        $old = Setting::get('mail', []);
        $data = $this->mail;
        // parola alanı boş bırakılırsa eskisi korunur; şifreli saklanır
        $data['password'] = $this->mail['password'] !== '' ? Crypt::encryptString($this->mail['password']) : ($old['password'] ?? null);
        Setting::put('mail', $data);
        Setting::put('notify.mail_events', array_values(array_intersect($this->mailEvents, array_keys(Alerts::EVENTS))));
        Setting::put('notify.customer_expiry', $this->customerExpiry);
        $this->hasPassword = ! empty($data['password']);
        $this->mail['password'] = '';
        $this->dispatch('toast', type: 'ok', message: __('Bildirim ayarları kaydedildi.'));
    }

    public function testMail(): void
    {
        $this->saveMail();
        if (! Alerts::mailConfigured()) {
            $this->addError('mail.host', __('Önce SMTP sunucusunu gir.'));

            return;
        }
        Alerts::applyMailConfig();
        try {
            Mail::to(auth()->user()->email)->send(new \App\Mail\NpMail(\App\Services\MailTemplates::render('test', [])));
            $this->dispatch('toast', type: 'ok', message: __('Deneme e-postası :email adresine gönderildi.', ['email' => auth()->user()->email]));
        } catch (\Throwable $e) {
            $this->addError('mail.host', __('Gönderilemedi: ').\Illuminate\Support\Str::limit($e->getMessage(), 200));
        }
    }

    public function render()
    {
        $q = auth()->user()->notifications()->latest();
        if ($this->filter === 'unread') {
            $q->whereNull('read_at');
        }

        return view('livewire.notifications', [
            'items' => $this->tab === 'list' ? $q->paginate(25) : collect(),
            'unread' => auth()->user()->unreadNotifications()->count(),
        ])->title($this->tab === 'settings' ? __('E-posta ayarları') : __('Bildirimler'));
    }
}
