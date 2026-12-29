<?php

namespace App\Livewire;

use App\Mail\NpMail;
use App\Models\Setting;
use App\Services\Alerts;
use App\Services\MailTemplates as T;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts::app')]
class MailTemplates extends Component
{
    #[Url(as: 'sablon', except: 'admin_alert')]
    public string $key = 'admin_alert';

    #[Url(as: 'dil', except: '')]
    public string $lang = '';

    public array $tpl = ['subject' => '', 'body' => '', 'button' => ''];
    public array $layout = [];
    public bool $dirty = false;
    public bool $askReset = false;
    public ?string $pendingKey = null;

    public function mount(): void
    {
        if (! isset(T::catalog()[$this->key])) {
            $this->key = 'admin_alert';
        }
        if (! isset(\App\Support\Locale::SUPPORTED[$this->lang])) {
            $this->lang = app()->getLocale();
        }
        $this->layout = T::layout($this->lang);
        $this->tpl = T::get($this->key, $this->lang);
    }

    public function pick(string $key, bool $discard = false): void
    {
        if (! isset(T::catalog()[$key]) || $key === $this->key) {
            return;
        }
        if ($this->dirty && ! $discard) {
            $this->pendingKey = $key;

            return;
        }
        $this->pendingKey = null;
        $this->layout = T::layout($this->lang);
        $this->key = $key;
        $this->tpl = T::get($key, $this->lang);
        $this->dirty = false;
        $this->resetErrorBag();
    }

    /** Şablon dili değişince (kaydedilmemiş değişiklik varsa önce sorulur) */
    public function setLang(string $lang): void
    {
        if (! isset(\App\Support\Locale::SUPPORTED[$lang]) || $lang === $this->lang) {
            return;
        }
        if ($this->dirty) {
            $this->dispatch('toast', type: 'error', message: __('Önce değişiklikleri kaydet ya da varsayılana dön.'));

            return;
        }
        $this->lang = $lang;
        $this->layout = T::layout($lang);
        $this->tpl = T::get($this->key, $lang);
        $this->resetErrorBag();
    }

    public function updated(string $prop): void
    {
        if (str_starts_with($prop, 'tpl') || str_starts_with($prop, 'layout')) {
            $this->dirty = true;
        }
    }

    private function rules(): array
    {
        return [
            'tpl.subject' => ['required', 'string', 'max:200', 'not_regex:/[\r\n]/'],
            'tpl.body' => ['required', 'string', 'max:5000'],
            'tpl.button' => ['nullable', 'string', 'max:40'],
            'layout.color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'layout.brand' => ['required', 'string', 'max:60'],
            'layout.footer' => ['nullable', 'string', 'max:300'],
            'layout.show_server' => ['boolean'],
        ];
    }

    private function check(): bool
    {
        $this->validate($this->rules(), ['layout.color.regex' => __('Renk #RRGGBB biçiminde olmalı.'), 'tpl.subject.not_regex' => __('Konu tek satır olmalı.')],
            ['tpl.subject' => __('konu'), 'tpl.body' => __('metin'), 'tpl.button' => __('düğme yazısı'), 'layout.brand' => __('marka adı'), 'layout.footer' => __('alt bilgi')]);
        $unknown = T::unknownVars($this->key, $this->tpl['subject'].' '.$this->tpl['body'].' '.($this->tpl['button'] ?? ''));
        if ($unknown) {
            $this->addError('tpl.body', __('Bu şablonda olmayan değişken: ').implode(', ', array_map(fn ($v) => '{'.$v.'}', $unknown)));

            return false;
        }

        return true;
    }

    public function save(): void
    {
        if (! $this->check()) {
            return;
        }
        $all = T::saved();
        $all[$this->lang][$this->key] = ['subject' => trim($this->tpl['subject']), 'body' => rtrim(str_replace("\r", '', $this->tpl['body'])), 'button' => trim($this->tpl['button'] ?? '')];
        Setting::put('mail.templates', $all);
        $saved = array_diff_key((array) Setting::get('mail.layout', []), ['footer' => 1]);
        Setting::put('mail.layout', array_merge($saved, ['color' => strtoupper($this->layout['color']), 'brand' => trim($this->layout['brand']), 'footer_'.$this->lang => trim($this->layout['footer'] ?? ''), 'show_server' => (bool) $this->layout['show_server']]));
        $this->dirty = false;
        $this->dispatch('toast', type: 'ok', message: __('Şablon kaydedildi.'));
    }

    public function saveAndPick(): void
    {
        $next = $this->pendingKey;
        $this->pendingKey = null;
        $this->save();
        if (! $this->dirty && $next) {
            $this->pick($next);
        }
    }

    public function restoreDefault(): void
    {
        $all = T::saved();
        unset($all[$this->lang][$this->key]);
        Setting::put('mail.templates', $all);
        $this->tpl = T::get($this->key, $this->lang);
        $this->askReset = false;
        $this->dirty = false;
        $this->resetErrorBag();
        $this->dispatch('toast', type: 'ok', message: __('Şablon varsayılana döndü.'));
    }

    public function sendTest(): void
    {
        if (! $this->check()) {
            return;
        }
        if (! Alerts::mailConfigured()) {
            $this->dispatch('toast', type: 'error', message: __('Önce E-posta ayarlarından SMTP sunucusunu gir.'));

            return;
        }
        Alerts::applyMailConfig();
        try {
            $r = $this->preview();
            $r['subject'] = '['.__('Deneme').'] '.$r['subject'];
            Mail::to(auth()->user()->email)->send(new NpMail($r));
            $this->dispatch('toast', type: 'ok', message: __('Bu şablonla deneme e-postası :email adresine gönderildi (kaydedilmemiş değişiklikler dahil).', ['email' => auth()->user()->email]));
        } catch (\Throwable $e) {
            $this->dispatch('toast', type: 'error', message: __('Gönderilemedi: ').Str::limit($e->getMessage(), 160));
        }
    }

    /** Örnek değerlerle önizleme */
    private function preview(): array
    {
        return \App\Support\Locale::using($this->lang, fn () => $this->buildPreview());
    }

    private function buildPreview(): array
    {
        $sample = [
            'admin_alert' => ['baslik' => __('alpha.test: disk kotasının %92\'si dolu'), 'mesaj' => __('942 MB / 1024 MB. Kota dolunca site yeni dosya yazamaz (yüklemeler, önbellek).'), 'seviye' => __('uyarı'), '_level' => 'warning', 'olay' => __('Hesap disk kotası doluyor')],
            'customer_expiring' => ['alan_adi' => __('ornek.com'), 'kalan' => __('7 gün sonra'), 'bitis_tarihi' => now()->addDays(7)->translatedFormat('j F Y')],
            'login_new_device' => ['kullanici' => 'yonetici@ornek.com', 'cihaz' => 'Firefox · Windows', 'ip' => '203.0.113.7', 'zaman' => now()->translatedFormat('j F Y H:i')],
            'customer_login_new_device' => ['alan_adi' => __('ornek.com'), 'cihaz' => 'Chrome · Android', 'ip' => '203.0.113.7', 'zaman' => now()->translatedFormat('j F Y H:i')],
            'customer_ticket_reply' => ['alan_adi' => __('ornek.com'), 'talep_no' => '#00012', 'konu' => __('SSL sertifikası'), 'mesaj' => __('Sertifikanız yenilendi; sorun devam ederse yazın.')],
            'customer_welcome' => ['alan_adi' => __('ornek.com'), 'kullanici' => 'ornek', 'parola' => 'Xq7v-2mLp-9tRa', 'sftp_sunucu' => 'srv.ornek.net', 'sftp_port' => '22',
                'panel_adresi' => 'https://srv.ornek.net:4644', 'paket' => __('Başlangıç')],
            'customer_activation' => ['alan_adi' => __('ornek.com'), 'kullanici' => 'ornek', 'baglanti' => 'https://srv.ornek.net:4644/_np/parola/…', 'sure' => '48', 'sftp_sunucu' => 'srv.ornek.net', 'sftp_port' => '22',
                'panel_adresi' => 'https://srv.ornek.net:4644', 'paket' => __('Başlangıç')],
            'test' => [],
        ][$this->key] ?? [];
        $layout = array_merge(T::LAYOUT, $this->layout);
        if (! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $layout['color'])) {
            $layout['color'] = T::LAYOUT['color'];
        }

        return T::render($this->key, $sample, ($this->key === 'customer_activation' ? 'https://srv.ornek.net:4644/_np/parola/…' : (in_array($this->key, ['admin_alert', 'customer_welcome', 'customer_ticket_reply', 'login_new_device'], true) ? route('dashboard') : null)), [
            'subject' => (string) $this->tpl['subject'], 'body' => (string) $this->tpl['body'], 'button' => (string) ($this->tpl['button'] ?? ''),
        ], $layout);
    }

    public function render()
    {
        $cat = T::catalog();

        return view('livewire.mail-templates', [
            'catalog' => $cat,
            'vars' => $cat[$this->key][3],
            'preview' => $this->preview(),
            'custom' => collect(array_keys($cat))->mapWithKeys(fn ($k) => [$k => T::isCustom($k, $this->lang)]),
            'mailReady' => Alerts::mailConfigured(),
        ])->title(__('E-posta şablonları'));
    }
}
