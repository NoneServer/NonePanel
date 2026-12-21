<?php

namespace App\Livewire;

use App\Support\Docs;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Kullanım kılavuzu (karar #118): konu listesi, arama, konu görünümü. Müşteri alt sınıfı Customer\Help. */
#[Layout('layouts::docs')]
class Help extends Component
{
    public string $slug = '';

    #[Url(as: 'ara', except: '')]
    public string $q = '';

    protected function panel(): string
    {
        return 'root';
    }

    public function mount(?string $slug = null): void
    {
        $this->slug = (string) $slug;
        if ($this->slug !== '' && ! Docs::find($this->panel(), $this->slug)) {
            abort(404);
        }
    }

    public function render()
    {
        $panel = $this->panel();
        $doc = $this->slug !== '' ? Docs::find($panel, $this->slug) : null;
        $flat = array_values(Docs::all($panel));
        $i = $doc ? array_search($this->slug, array_column($flat, 'slug'), true) : false;

        return view('livewire.help', [
            'panel' => $panel,
            'sections' => Docs::sections($panel),
            'doc' => $doc,
            'html' => $doc ? Docs::anchor(Docs::html($doc['body'])) : '',
            'toc' => $doc ? Docs::toc($doc['body']) : [],
            'hits' => trim($this->q) !== '' ? Docs::search($panel, $this->q) : null,
            'prev' => $i !== false && $i > 0 ? $flat[$i - 1] : null,
            'next' => $i !== false && $i < count($flat) - 1 ? $flat[$i + 1] : null,
            'route' => $panel === 'root' ? 'help' : 'u.help',
            'minutes' => $doc ? max(1, (int) round(str_word_count(strip_tags($doc['body'])) / 180)) : 0,
            'total' => count($flat),
        ])->title($doc ? $doc['title'].' · '.__('Yardım') : __('Yardım'));
    }
}
