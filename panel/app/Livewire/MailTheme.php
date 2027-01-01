<?php

namespace App\Livewire;

use App\Mail\NpMail;
use App\Models\Setting;
use App\Services\Alerts;
use App\Services\MailTemplates as T;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Bütün e-postaların ortak teması (0.1.8): marka, logo, renkler, başlık stili, yazı tipi, alt bilgi */
#[Layout('layouts::app')]
class MailTheme extends Component
{
    #[Url(as: 'dil', except: '')]
    public string $lang = '';

    /** önizlemede gösterilen örnek şablon */
    public string $sample = 'customer_payment';

    public array $t = [];

    public bool $previewFooter = false;

    public function mount(): void
    {
        if (! isset(\App\Support\Locale::SUPPORTED[$this->lang])) {
            $this->lang = app()->getLocale();
        }
        $this->t = T::layout($this->lang);
    }

    public function setLang(string $lang): void
    {
        if (! isset(\App\Support\Locale::SUPPORTED[$lang]) || $lang === $this->lang) {
            return;
        }
        $footer = T::layout($lang)['footer'];
        $this->lang = $lang;
        $this->t['footer'] = $footer; // yalnızca alt bilgi dile göre; diğer ayarlar ortak
    }

    public function togglePreview(string $id): void
    {
        $this->previewFooter = ! $this->previewFooter;
    }

    private function rules(): array
    {
        return [
            't.brand' => ['required', 'string', 'max:60'],
            't.color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            't.bg' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            't.button_text' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            't.logo' => ['nullable', 'string', 'max:500', 'regex:#^https://[^\s"\'<>]+$#'],
            't.header' => ['required', 'in:bar,band,none'],
            't.font' => ['required', 'in:'.implode(',', array_keys(T::FONTS))],
            't.align' => ['required', 'in:left,center'],
            't.radius' => ['required', 'integer', 'between:0,24'],
            't.footer' => ['nullable', 'string', 'max:1000'],
            't.show_server' => ['boolean'],
        ];
    }

    public function save(): void
    {
        $this->validate($this->rules(), [
            't.color.regex' => __('Renk #RRGGBB biçiminde olmalı.'), 't.bg.regex' => __('Renk #RRGGBB biçiminde olmalı.'), 't.button_text.regex' => __('Renk #RRGGBB biçiminde olmalı.'),
            't.logo.regex' => __('Logo adresi https:// ile başlamalı.'),
        ], ['t.brand' => __('marka adı'), 't.logo' => __('logo adresi'), 't.footer' => __('alt bilgi'), 't.radius' => __('köşe yuvarlaklığı')]);
        $l = T::cleanLayout($this->t);
        $saved = array_diff_key((array) Setting::get('mail.layout', []), ['footer' => 1]);
        Setting::put('mail.layout', array_merge($saved, [
            'color' => strtoupper($l['color']), 'bg' => strtoupper($l['bg']), 'button_text' => strtoupper($l['button_text']), 'brand' => trim($l['brand']),
            'logo' => $l['logo'], 'header' => $l['header'], 'font' => $l['font'], 'align' => $l['align'], 'radius' => $l['radius'], 'show_server' => $l['show_server'],
            'footer_'.$this->lang => trim(str_replace("\r", '', (string) ($this->t['footer'] ?? ''))),
        ]));
        Log::info('e-posta teması değişti', ['by' => auth()->user()->email]);
        $this->dispatch('toast', type: 'ok', message: __('E-posta teması kaydedildi; bütün e-postalarda kullanılır.'));
    }

    public function restoreDefault(): void
    {
        $this->t = array_merge(T::LAYOUT, ['footer' => \App\Support\Locale::using($this->lang, fn () => T::defaultFooter())]);
        $this->dispatch('toast', type: 'ok', message: __('Varsayılan tema yüklendi; kaydedince uygulanır.'));
    }

    public function sendTest(): void
    {
        if (! Alerts::mailConfigured()) {
            $this->dispatch('toast', type: 'error', message: __('Önce E-posta ayarlarından SMTP sunucusunu gir.'));

            return;
        }
        Alerts::applyMailConfig();
        try {
            $r = $this->preview();
            $r['subject'] = '['.__('Deneme').'] '.$r['subject'];
            Mail::to(auth()->user()->email)->send(new NpMail($r));
            $this->dispatch('toast', type: 'ok', message: __('Deneme e-postası :email adresine gönderildi (kaydedilmemiş değişiklikler dahil).', ['email' => auth()->user()->email]));
        } catch (\Throwable $e) {
            $this->dispatch('toast', type: 'error', message: __('Gönderilemedi: ').Str::limit($e->getMessage(), 160));
        }
    }

    private function preview(): array
    {
        return \App\Support\Locale::using($this->lang, function () {
            $samples = [
                'customer_payment' => [['siparis_no' => 'NP-2027-000042', 'tutar' => '1.200,00 ₺', 'paket' => __('Başlangıç'), 'alan_adi' => __('ornek.com'),
                    'siparis_baglantisi' => 'https://srv.ornek.net:4644/satin-al/siparis/…', 'makbuz' => 'https://srv.ornek.net:4644/satin-al/siparis/…/makbuz'], 'https://srv.ornek.net:4644/satin-al/siparis/…'],
                'customer_expiring' => [['alan_adi' => __('ornek.com'), 'kalan' => __('7 gün sonra'), 'bitis_tarihi' => now()->addDays(7)->translatedFormat('j F Y'), 'odeme_baglantisi' => 'https://srv.ornek.net:4644/odemeler'], 'https://srv.ornek.net:4644/odemeler'],
                'admin_alert' => [['baslik' => __('alpha.test: disk kotasının %92\'si dolu'), 'mesaj' => __('942 MB / 1024 MB. Kota dolunca site yeni dosya yazamaz (yüklemeler, önbellek).'), 'seviye' => __('uyarı'), '_level' => 'warning', 'olay' => __('Hesap disk kotası doluyor')], route('dashboard')],
            ];
            [$vars, $url] = $samples[$this->sample] ?? $samples['customer_payment'];

            return T::render(isset($samples[$this->sample]) ? $this->sample : 'customer_payment', $vars, $url, null, T::cleanLayout($this->t));
        });
    }

    public function render()
    {
        return view('livewire.mail-theme', [
            'preview' => $this->preview(),
            'mailReady' => Alerts::mailConfigured(),
            'footerPreview' => $this->previewFooter ? (T::footerHtml(T::fill((string) ($this->t['footer'] ?? ''), ['sunucu' => gethostname(), 'tarih' => now()->translatedFormat('j F Y H:i')]), $this->t['color'] ?? '#E5383B') ?: '<p>—</p>') : false,
        ])->title(__('E-posta teması'));
    }
}
