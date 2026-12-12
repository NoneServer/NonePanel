<?php

namespace App\Livewire;

use App\Models\Setting;
use App\Support\Brand;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Görünüm (karar #101): panel adı, logo, vurgu rengi, varsayılan tema, müşteri paneli destek bilgileri ve giriş metni. */
#[Layout('layouts::app')]
class Appearance extends Component
{
    use WithFileUploads;

    public string $name = '';
    public string $accent = 'kirmizi';
    public string $theme = 'dark';
    public string $supportEmail = '';
    public string $supportUrl = '';
    public string $supportPhone = '';
    public string $headline = '';
    public string $text = '';
    public $logo = null;

    public function mount(): void
    {
        $b = Brand::all();
        $this->name = (string) $b['name'];
        $this->accent = isset(Brand::ACCENTS[$b['accent']]) ? $b['accent'] : 'kirmizi';
        $this->theme = Brand::theme();
        $this->supportEmail = (string) $b['support_email'];
        $this->supportUrl = (string) $b['support_url'];
        $this->supportPhone = (string) $b['support_phone'];
        $this->headline = (string) $b['customer_headline'];
        $this->text = (string) $b['customer_text'];
    }

    public function save(): void
    {
        $this->validate([
            'name' => ['nullable', 'string', 'max:40'],
            'accent' => ['required', 'in:'.implode(',', array_keys(Brand::ACCENTS))],
            'theme' => ['required', 'in:dark,light'],
            'supportEmail' => ['nullable', 'email:rfc', 'max:190'],
            'supportUrl' => ['nullable', 'url:https,http', 'max:255'],
            'supportPhone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+() .-]*$/'],
            'headline' => ['nullable', 'string', 'max:80'],
            'text' => ['nullable', 'string', 'max:200'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:512', 'dimensions:max_width=1024,max_height=1024'],
        ], [], ['name' => __('panel adı'), 'supportEmail' => __('destek e-postası'), 'supportUrl' => __('destek adresi'), 'supportPhone' => __('destek telefonu'),
            'headline' => __('başlık'), 'text' => __('açıklama'), 'logo' => __('logo')]);
        $data = Brand::all();
        if ($this->logo) {
            $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$this->logo->getMimeType()] ?? null;
            if (! $ext || ! @getimagesize($this->logo->getRealPath())) {
                $this->addError('logo', __('Logo PNG, JPG ya da WebP olmalı.'));

                return;
            }
            $dir = storage_path('app/brand');
            @mkdir($dir, 0750, true);
            $file = 'logo-'.bin2hex(random_bytes(8)).'.'.$ext;
            copy($this->logo->getRealPath(), $dir.'/'.$file);
            if ($old = Brand::logoPath()) {
                @unlink($old);
            }
            $data['logo'] = $file;
            $this->logo = null;
        }
        Setting::put('appearance', array_merge($data, [
            'name' => trim($this->name), 'accent' => $this->accent, 'theme' => $this->theme,
            'support_email' => trim($this->supportEmail), 'support_url' => trim($this->supportUrl), 'support_phone' => trim($this->supportPhone),
            'customer_headline' => trim($this->headline), 'customer_text' => trim($this->text),
        ]));
        Brand::forget();
        // renk ve ad yerleşimde de değiştiği için sayfa yenilenir
        session()->flash('np-toast', ['type' => 'ok', 'message' => __('Görünüm kaydedildi.')]);
        $this->redirectRoute('appearance', navigate: false);
    }

    public function removeLogo(): void
    {
        if ($old = Brand::logoPath()) {
            @unlink($old);
        }
        Setting::put('appearance', array_merge(Brand::all(), ['logo' => null]));
        Brand::forget();
        session()->flash('np-toast', ['type' => 'ok', 'message' => __('Logo kaldırıldı.')]);
        $this->redirectRoute('appearance', navigate: false);
    }

    public function render()
    {
        return view('livewire.appearance', ['logoUrl' => Brand::logoUrl()])->title(__('Görünüm'));
    }
}
