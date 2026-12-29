<?php

namespace App\Livewire\Ai;

use App\Ai\AiException;
use App\Ai\Assistant;
use App\Ai\Provider;
use App\Ai\Tools;
use App\Models\AiConversation;
use App\Models\Setting;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Yapay zekâ asistanı (karar #114). Root: sunucunun tamamı, anahtar panel ayarında (Setting "ai").
 * Müşteri alt sınıfı (Customer\Assistant): yalnızca kendi hesabı, anahtar hesap kaydında; NoneCore orada CustomerCore.
 * Anahtar hiçbir zaman bileşen durumuna (tarayıcıya giden anlık görüntüye) konmaz.
 */
#[Layout('layouts::app')]
class Index extends Component
{
    #[Url(as: 'sohbet', except: 0)]
    public int $cid = 0;

    public string $input = '';
    public bool $working = false;
    public ?string $error = null;

    public ?string $modal = null; // settings | delete
    public string $sProvider = 'anthropic';
    public string $sKey = '';
    public string $sModel = '';
    public string $sBase = '';
    public bool $sWrite = true;
    public string $sFallback = '';
    public bool $hasKey = false;
    public array $models = [];
    public int $target = 0;

    protected function scope(): string
    {
        return Tools::ROOT;
    }

    /** @return array{0: string, 1: int} */
    protected function owner(): array
    {
        return ['admin', (int) auth()->id()];
    }

    protected function loadSettings(): ?array
    {
        return Assistant::settings(Tools::ROOT);
    }

    protected function storeSettings(?array $packed): void
    {
        Setting::put('ai', $packed);
    }

    /** Modele verilen bağlam (60 sn önbellek) */
    protected function context(NoneCore $core): string
    {
        return Cache::remember('ai.ctx.root', 60, function () use ($core) {
            try {
                $info = $core->call('system.info', timeout: 20);
                $acc = collect($core->call('account.list', timeout: 30)['accounts'] ?? []);
                $names = $acc->take(60)->map(fn ($a) => $a['username'].' ('.$a['domain'].($a['status'] !== 'active' ? ', '.$a['status'] : '').')')->implode(', ');

                return "Context: server {$info['hostname']} ({$info['os']}), NoneCore {$info['nonecore_version']}. ".$acc->count()." hosting accounts: {$names}.";
            } catch (NoneCoreException) {
                return '';
            }
        });
    }

    public function mount(): void
    {
        $this->pruneConversations();
        if ($this->cid && ! $this->conv()) {
            $this->cid = 0;
        }
        $this->working = $this->needsStep($this->conv());
    }

    /** Araç sonuçları modele henüz iletilmediyse (sayfa yenilendi, istek kesildi) zincir sürmeli */
    protected function needsStep(?AiConversation $c): bool
    {
        $last = $c ? collect($c->messages ?? [])->last() : null;

        return $c && ! $c->pending && ($last['role'] ?? '') === 'tool';
    }

    protected function conv(): ?AiConversation
    {
        if (! $this->cid) {
            return null;
        }
        return $this->findConversation($this->cid);
    }

    // ------------------------------------------------------------------ sohbet kaydı (müşteri sürecinde aracı üzerinden, karar #158)

    protected function pruneConversations(): void
    {
        [$t, $id] = $this->owner();
        // 90 günden eski sohbetler silinir
        AiConversation::ownedBy($t, $id)->where('updated_at', '<', now()->subDays(90))->delete();
    }

    protected function findConversation(int $cid): ?AiConversation
    {
        [$t, $id] = $this->owner();

        return AiConversation::ownedBy($t, $id)->find($cid);
    }

    protected function createConversation(): AiConversation
    {
        [$t, $id] = $this->owner();

        return AiConversation::create(['owner_type' => $t, 'owner_id' => $id, 'messages' => []]);
    }

    protected function deleteConversation(int $cid): void
    {
        [$t, $id] = $this->owner();
        AiConversation::ownedBy($t, $id)->whereKey($cid)->delete();
    }

    protected function listConversations()
    {
        [$t, $id] = $this->owner();

        return AiConversation::ownedBy($t, $id)->orderByDesc('updated_at')->limit(50)->get(['id', 'title', 'updated_at']);
    }

    protected function engine(NoneCore $core): ?Assistant
    {
        $s = $this->loadSettings();

        return $s ? new Assistant($this->scope(), $core, $s, $this->context($core)) : null;
    }

    public function newChat(): void
    {
        $this->cid = 0;
        $this->input = '';
        $this->error = null;
        $this->working = false;
    }

    public function open(int $id): void
    {
        $this->cid = $id;
        if (! $this->conv()) {
            $this->cid = 0;
        }
        $this->error = null;
        $this->working = $this->needsStep($this->conv());
        if ($this->working) {
            $this->dispatch('np-ai-next', id: $this->getId());
        }
    }

    public function ask(NoneCore $core, string $text): void
    {
        $this->input = $text;
        $this->send($core);
    }

    public function send(NoneCore $core): void
    {
        $text = trim($this->input);
        if ($text === '' || $this->working) {
            return;
        }
        if (mb_strlen($text) > 8000) {
            $this->error = __('Mesaj çok uzun (en fazla 8000 karakter).');

            return;
        }
        $e = $this->engine($core);
        if (! $e) {
            $this->openSettings();

            return;
        }
        $c = $this->conv();
        if ($c && $c->pending) {
            $this->error = __('Önce bekleyen işlemi onayla ya da reddet.');

            return;
        }
        if ($this->needsStep($c)) { // model önceki sonuçları henüz yanıtlamadı: önce o (yazılan metin kutuda kalır)
            $this->working = true;
            $this->dispatch('np-ai-next', id: $this->getId());

            return;
        }
        if (! $c) {
            $c = $this->createConversation();
            $this->cid = $c->id;
        }
        $e->userMessage($c, $text);
        $this->input = '';
        $this->error = null;
        $this->working = true;
        $this->dispatch('np-ai-next', id: $this->getId());
    }

    /** Bir model adımı (tarayıcı np-ai-next ile ister) */
    public function step(NoneCore $core): void
    {
        $c = $this->conv();
        $e = $this->engine($core);
        if (! $this->working || ! $c || ! $e) {
            $this->working = false;

            return;
        }
        [$t, $id] = $this->owner();
        try {
            $r = $e->step($c, 'ai:'.$t.':'.$id);
        } catch (AiException $ex) {
            \Illuminate\Support\Facades\Log::warning('asistan: '.$this->scope().' '.($this->loadSettings()['provider'] ?? '?').'/'.($this->loadSettings()['model'] ?? '?').': '.$ex->getMessage());
            $this->error = $ex->getMessage();
            $this->working = false;

            return;
        }
        $this->working = $r === 'continue';
        if ($this->working) {
            $this->dispatch('np-ai-next', id: $this->getId());
        }
    }

    public function decide(NoneCore $core, string $callId, bool $approve): void
    {
        $c = $this->conv();
        $e = $this->engine($core);
        if (! $c || ! $e || ! $c->pending) {
            return;
        }
        $r = $e->resolve($c, $callId, $approve);
        if ($r === 'continue') {
            $this->working = true;
            $this->dispatch('np-ai-next', id: $this->getId());
        }
    }

    public function stop(): void
    {
        $this->working = false;
    }

    public function askDelete(int $id): void
    {
        $this->target = $id;
        $this->modal = 'delete';
    }

    public function doDelete(): void
    {
        $this->deleteConversation((int) $this->target);
        if ($this->cid === $this->target) {
            $this->newChat();
        }
        $this->modal = null;
    }

    // ------------------------------------------------------------------ ayarlar

    public function openSettings(): void
    {
        $s = $this->loadSettings();
        $this->resetErrorBag();
        $this->sProvider = $s['provider'] ?? 'anthropic';
        $this->sModel = $s['model'] ?? '';
        $this->sBase = $s['base_url'] ?? '';
        $this->sWrite = (bool) ($s['write'] ?? true);
        $this->sFallback = (string) ($s['fallback'] ?? '');
        $this->hasKey = (bool) $s;
        $this->sKey = '';
        $this->models = collect([$this->sModel, $this->sFallback])->filter()->unique()->map(fn ($m) => ['id' => $m, 'name' => $m])->values()->all();
        $this->modal = 'settings';
    }

    public function updatedSProvider(): void
    {
        $this->models = [];
        $this->sModel = '';
        $s = $this->loadSettings();
        $this->hasKey = $s && $s['provider'] === $this->sProvider;
    }

    /** Girilen (ya da kayıtlı) anahtarla model listesini getirir; anahtarın çalıştığını da gösterir */
    public function loadModels(): void
    {
        $this->resetErrorBag();
        $key = trim($this->sKey);
        if ($key === '') {
            $s = $this->loadSettings();
            $key = $s && $s['provider'] === $this->sProvider ? $s['key'] : '';
        }
        if ($key === '') {
            $this->addError('sKey', __('Önce anahtarı gir.'));

            return;
        }
        try {
            $list = Provider::make($this->sProvider, $key, '', $this->base())->models();
        } catch (AiException $e) {
            $this->addError('sKey', $e->getMessage());

            return;
        }
        if (! $list) {
            $this->addError('sKey', __('Bu anahtarla kullanılabilir model bulunamadı.'));

            return;
        }
        $this->models = $list;
        if ($this->sModel === '' || ! collect($list)->contains('id', $this->sModel)) {
            $this->sModel = self::suggest($this->sProvider, $list);
        }
        // yedek model önerisi: hafif ve az yoğun model (Gemini'de Flash-Lite, Claude'da Haiku, OpenAI'da Luna/mini)
        if ($this->sFallback === '' || ! collect($list)->contains('id', $this->sFallback)) {
            $sug = self::suggestFallback($this->sProvider, $list);
            $this->sFallback = $sug !== $this->sModel ? $sug : '';
        }
    }

    /** Önerilen varsayılan model: Claude'da Sonnet, Gemini'de Flash (ücretsiz katmanı olan), OpenAI'da Terra */
    public static function suggest(string $provider, array $list): string
    {
        $ids = array_column($list, 'id');
        $pick = fn (string $re) => collect($ids)->first(fn ($i) => preg_match($re, $i));
        // aynı kalıptaki en yeni sürüm (listede eskiler de olur; eski modeller yeni hesaplara kapanabiliyor)
        $newest = fn (string $re) => collect($ids)->filter(fn ($i) => preg_match($re, $i))
            ->sort(fn ($a, $b) => version_compare(preg_replace($re, '$1', $b), preg_replace($re, '$1', $a)))->first();

        return match ($provider) {
            'anthropic' => $pick('/sonnet/') ?? $ids[0],
            'gemini' => $pick('/^gemini-flash-latest$/') ?? $newest('/^gemini-([\d.]+)-flash$/') ?? $pick('/flash(?!-lite)/') ?? $ids[0],
            // OpenAI: en yeni Terra (orta sınıf, araç kullanımı iyi, makul fiyat); yoksa Luna; Astra/Sol pahalı olduğu için önerilmez
            default => $newest('/^gpt-([\d.]+)-terra$/') ?? $newest('/^gpt-([\d.]+)-luna$/') ?? $pick('/^gpt-[\d.]+(-mini)?$/') ?? $ids[0],
        };
    }

    public static function suggestFallback(string $provider, array $list): string
    {
        $ids = array_column($list, 'id');
        $pick = fn (string $re) => collect($ids)->first(fn ($i) => preg_match($re, $i));
        $newest = fn (string $re) => collect($ids)->filter(fn ($i) => preg_match($re, $i))
            ->sort(fn ($a, $b) => version_compare(preg_replace($re, '$1', $b), preg_replace($re, '$1', $a)))->first();

        return match ($provider) {
            'anthropic' => $pick('/haiku/') ?? '',
            'gemini' => $pick('/^gemini-flash-lite-latest$/') ?? $newest('/^gemini-([\d.]+)-flash-lite$/') ?? '',
            default => $newest('/^gpt-([\d.]+)-luna$/') ?? $pick('/^gpt-[\d.]+-mini$/') ?? '',
        } ?? '';
    }

    protected function base(): string
    {
        return $this->scope() === Tools::ROOT && $this->sProvider === 'openai' ? trim($this->sBase) : '';
    }

    public function saveSettings(): void
    {
        $this->resetErrorBag();
        if (! array_key_exists($this->sProvider, Provider::LIST)) {
            return;
        }
        $old = $this->loadSettings();
        $key = trim($this->sKey) !== '' ? trim($this->sKey) : (($old && $old['provider'] === $this->sProvider) ? $old['key'] : '');
        if ($key === '' || mb_strlen($key) > 400) {
            $this->addError('sKey', __('Anahtarı gir.'));

            return;
        }
        $base = $this->base();
        if ($base !== '' && ! preg_match('#^https://[a-z0-9.-]+(:\d+)?(/[A-Za-z0-9._~/-]*)?$#i', $base)) {
            $this->addError('sBase', __('Adres https:// ile başlamalı.'));

            return;
        }
        if ($this->sModel === '' || ! preg_match('/^[A-Za-z0-9._:\/@-]{1,120}$/', $this->sModel)) {
            $this->addError('sModel', __('"Modelleri getir" ile bir model seç.'));

            return;
        }
        try {
            Provider::make($this->sProvider, $key, $this->sModel, $base)->models(); // anahtar çalışıyor mu
        } catch (AiException $e) {
            $this->addError('sKey', $e->getMessage());

            return;
        }
        $fb = ($this->sFallback !== '' && $this->sFallback !== $this->sModel && preg_match('/^[A-Za-z0-9._:\/@-]{1,120}$/', $this->sFallback)) ? $this->sFallback : '';
        $this->storeSettings(Assistant::pack(['provider' => $this->sProvider, 'key' => $key, 'model' => $this->sModel, 'fallback' => $fb, 'base_url' => $base, 'write' => $this->sWrite]));
        $this->sKey = '';
        $this->modal = null;
        $this->dispatch('toast', type: 'ok', message: __('Asistan ayarları kaydedildi.'));
    }

    public function removeSettings(): void
    {
        $this->storeSettings(null);
        $this->modal = null;
        $this->dispatch('toast', type: 'ok', message: __('Anahtar silindi.'));
    }

    // ------------------------------------------------------------------ görünüm

    public static function markdown(string $text): string
    {
        return Str::markdown($text, ['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]);
    }

    protected function suggestions(): array
    {
        return [
            __('Sunucunun genel durumu nasıl? Sorun görüyor musun?'),
            __('Son bir saatte sistem günlüklerinde hata var mı?'),
            __('Sertifikası 20 gün içinde bitecek site var mı?'),
            __('Şu an engellenen IP adresleri ve nedenleri neler?'),
        ];
    }

    protected function viewData(): array
    {
        $s = $this->loadSettings();

        return [
            'customer' => $this->scope() === Tools::CUSTOMER,
            'configured' => (bool) $s,
            'current' => $s,
            'conv' => $this->conv(),
            'list' => $this->listConversations(),
            'tools' => Tools::all(),
            'suggestions' => $this->suggestions(),
            'providers' => Provider::LIST,
        ];
    }

    public function render()
    {
        return view('livewire.ai.index', $this->viewData())->title(__('Asistan'));
    }
}
