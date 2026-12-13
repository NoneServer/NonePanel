<?php

namespace App\Livewire\Ai;

use App\Services\NoneCore;

/**
 * Her sayfada açılan asistan paneli (root). Tam sayfa asistanla aynı motor ve sohbetler; sayfa değişince
 * (@persist) açık kalır. Modele kullanıcının o an baktığı panel sayfası da söylenir.
 */
class Drawer extends Index
{
    public int $cid = 0; // adres satırına yazılmaz (üst sınıftaki #[Url] burada yok)

    public function mount(): void
    {
        [$t, $id] = $this->owner();
        $this->cid = (int) \App\Models\AiConversation::ownedBy($t, $id)->where('updated_at', '>', now()->subHours(12))->latest('updated_at')->value('id');
        $this->working = $this->needsStep($this->conv());
    }

    protected function context(NoneCore $core): string
    {
        return parent::context($core).self::pageContext();
    }

    /** Livewire isteğinin Referer'ı kullanıcının o an açık olan panel sayfasıdır (wire:navigate sonrasında da) */
    public static function pageContext(): string
    {
        $ref = (string) request()->headers->get('referer', '');
        $path = parse_url($ref, PHP_URL_PATH) ?: '';
        $query = parse_url($ref, PHP_URL_QUERY) ?: '';
        if ($path === '' || ! preg_match('#^/[A-Za-z0-9/_.-]*$#', $path)) {
            return '';
        }

        return "\nThe user opened you from the panel page \"".$path.($query !== '' ? '?'.substr($query, 0, 120) : '')."\". If the question says \"this page\" or \"here\", it refers to that page.";
    }

    public function render()
    {
        return view('livewire.ai.drawer', $this->viewData());
    }
}
