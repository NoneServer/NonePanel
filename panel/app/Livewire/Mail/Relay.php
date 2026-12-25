<?php

namespace App\Livewire\Mail;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Component;

/**
 * Dış SMTP ile gönderim (karar #156, yalnızca root): e-posta doğrudan değil, seçilen servis üzerinden çıkar.
 * Kaydederken NoneCore servise bağlanıp kimlik doğrular; parola panele hiç geri dönmez.
 */
class Relay extends Component
{
    /** anahtar => [ad, sunucu, port, kullanıcı adı ipucu, SPF include, not] */
    public const PROVIDERS = [
        'gmail' => ['Gmail / Google Workspace', 'smtp.gmail.com', 587, 'ad@gmail.com', 'include:_spf.google.com', 'gmail'],
        'm365' => ['Microsoft 365', 'smtp.office365.com', 587, 'ad@firma.com', 'include:spf.protection.outlook.com', 'm365'],
        'brevo' => ['Brevo', 'smtp-relay.brevo.com', 587, '1a2b3c@smtp-brevo.com', 'include:spf.brevo.com', 'service'],
        'ses' => ['Amazon SES', 'email-smtp.eu-central-1.amazonaws.com', 587, 'AKIA…', 'include:amazonses.com', 'ses'],
        'mailgun' => ['Mailgun', 'smtp.eu.mailgun.org', 587, 'postmaster@mg.alanadi.com', 'include:mailgun.org', 'service'],
        'sendgrid' => ['SendGrid', 'smtp.sendgrid.net', 587, 'apikey', 'include:sendgrid.net', 'service'],
        'zoho' => ['Zoho Mail', 'smtp.zoho.eu', 587, 'ad@firma.com', 'include:zoho.eu', 'gmail'],
        'custom' => ['Özel SMTP', '', 587, 'kullanici@ornek.com', '', 'custom'],
    ];

    public array $cfg = [];

    public array $mailDomains = [];

    public ?string $error = null;

    public bool $open = false;

    public string $provider = 'gmail';

    public string $host = '';

    public int $port = 587;

    public string $username = '';

    public string $password = '';

    public string $scope = 'all';

    public array $domains = [];

    public string $testTo = '';

    public ?array $test = null;

    public function mount(NoneCore $core): void
    {
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->cfg = $core->call('mail.relay.get', timeout: 20);
            $this->mailDomains = $this->cfg['mail_domains'] ?? [];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->errorCode === 'not_installed' ? null : $e->getMessage();
            $this->cfg = [];
        }
    }

    public function edit(): void
    {
        $this->resetErrorBag();
        $c = $this->cfg;
        $this->provider = ($c['provider'] ?? '') !== '' && isset(self::PROVIDERS[$c['provider']]) ? $c['provider'] : 'gmail';
        $this->host = $c['host'] ?? '' ?: self::PROVIDERS[$this->provider][1];
        $this->port = (int) ($c['port'] ?? 0) ?: self::PROVIDERS[$this->provider][2];
        $this->username = $c['username'] ?? '';
        $this->password = '';
        $this->scope = $c['scope'] ?? 'all' ?: 'all';
        $this->domains = $c['domains'] ?? [];
        $this->test = null;
        $this->open = true;
    }

    public function updatedProvider(): void
    {
        if (! isset(self::PROVIDERS[$this->provider])) {
            $this->provider = 'custom';
        }
        [, $h, $p] = self::PROVIDERS[$this->provider];
        $this->host = $h;
        $this->port = $p;
        if ($this->provider === 'sendgrid') {
            $this->username = 'apikey';
        }
    }

    public function save(NoneCore $core): void
    {
        $this->validate([
            'provider' => ['required', 'in:'.implode(',', array_keys(self::PROVIDERS))],
            'host' => ['required', 'string', 'max:253', 'regex:/^[a-z0-9.-]+$/i'],
            'port' => ['required', 'integer', 'in:25,465,587,2525'],
            'username' => ['required', 'string', 'max:254'],
            'password' => [($this->cfg['has_password'] ?? false) && $this->username === ($this->cfg['username'] ?? '') && $this->host === ($this->cfg['host'] ?? '') ? 'nullable' : 'required', 'string', 'max:512'],
            'scope' => ['required', 'in:all,domains'],
            'domains' => ['exclude_unless:scope,domains', 'required', 'array', 'min:1'],
        ], ['domains.required' => __('En az bir alan adı seç.')], ['host' => __('SMTP sunucusu'), 'username' => __('kullanıcı adı'), 'password' => __('parola')]);
        @set_time_limit(400);
        try {
            $this->cfg = $core->call('mail.relay.set', ['enabled' => true, 'provider' => $this->provider, 'host' => strtolower(trim($this->host)), 'port' => $this->port,
                'username' => trim($this->username), 'password' => $this->password, 'scope' => $this->scope, 'domains' => array_values($this->domains)], timeout: 360)
                + ['mail_domains' => $this->mailDomains];
        } catch (NoneCoreException $e) {
            $this->addError('password', $e->getMessage());

            return;
        }
        $this->password = '';
        $this->open = false;
        cache()->forget('np.mail.ptr');
        $this->dispatch('mail-relay-changed');
        $this->dispatch('toast', type: 'ok', message: __('Dış SMTP açıldı: e-posta :h üzerinden gönderiliyor.', ['h' => $this->cfg['host'] ?? '']));
    }

    public function disable(NoneCore $core): void
    {
        try {
            $this->cfg = $core->call('mail.relay.set', ['enabled' => false], timeout: 120) + ['mail_domains' => $this->mailDomains];
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->open = false;
        cache()->forget('np.mail.ptr');
        $this->dispatch('mail-relay-changed');
        $this->dispatch('toast', type: 'ok', message: __('Dış SMTP kapatıldı: e-posta yeniden doğrudan sunucudan gönderiliyor.'));
    }

    public function sendTest(NoneCore $core): void
    {
        $this->validate(['testTo' => ['required', 'email:rfc', 'max:254']], [], ['testTo' => __('alıcı')]);
        @set_time_limit(150);
        try {
            $this->test = $core->call('mail.relay.test', ['to' => $this->testTo], timeout: 120);
        } catch (NoneCoreException $e) {
            $this->test = ['status' => 'error', 'detail' => $e->getMessage()];
        }
    }

    public function render()
    {
        return view('livewire.mail.relay', ['providers' => self::PROVIDERS]);
    }
}
