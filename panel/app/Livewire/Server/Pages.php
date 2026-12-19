<?php

namespace App\Livewire\Server;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Sunucu sayfaları (karar #131): hata, askı, "site yok" ve yeni site karşılama sayfasını düzenle, önizle, varsayılana dön */
#[Layout('layouts::app')]
#[Title('Sunucu sayfaları')]
class Pages extends Component
{
    public const LABELS = [
        'welcome' => ['Yeni site karşılama sayfası', 'Yeni açılan her sitenin public_html/index.html dosyası. Site sahibi kendi dosyalarını yükleyene kadar görünür.'],
        'no-site' => ['Bu adreste site yok', 'Sunucu adı, IP adresi ya da sunucuda tanımlı olmayan bir alan adıyla gelindiğinde görünür.'],
        '404' => ['404 · Sayfa bulunamadı', 'Sitede olmayan bir dosya istendiğinde nginx bu sayfayı gösterir (uygulamaların kendi 404 sayfalarına dokunulmaz).'],
        '403' => ['403 · Erişim engellendi', 'Gizli dosya, klasör listesi ya da güvenlik kuralıyla engellenen istekler.'],
        '50x' => ['50x · Site yanıt veremiyor', 'PHP ya da uygulama çalışmadığında (500, 502, 503, 504).'],
        'suspended' => ['Askıya alınmış site', 'Askıya alınan hesabın tüm alan adlarında görünür.'],
        'panel-down' => ['Panel yanıt vermiyor', 'Panelin PHP servisi çalışmadığında panel adresinde görünür.'],
    ];

    public string $name = 'welcome';
    public string $html = '';
    public array $pages = [];
    public string $variable = '{{alan_adi}}';
    public string $view = 'edit';          // edit | current | default
    public bool $applyExisting = true;
    public bool $confirmReset = false;
    public ?string $error = null;

    public function mount(NoneCore $core): void
    {
        $this->load($core);
        $this->html = $this->pages[$this->name]['html'] ?? '';
    }

    private function load(NoneCore $core): void
    {
        try {
            $r = $core->call('pages.list');
            $this->pages = collect($r['pages'] ?? [])->keyBy('name')->all();
            $this->variable = $r['variable'] ?? $this->variable;
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function pick(string $name): void
    {
        if (! isset($this->pages[$name])) {
            return;
        }
        $this->name = $name;
        $this->html = $this->pages[$name]['html'];
        $this->view = 'edit';
        $this->resetErrorBag();
    }

    public function loadDefault(): void
    {
        $this->html = $this->pages[$this->name]['default'] ?? '';
        $this->view = 'edit';
        $this->dispatch('toast', type: 'ok', message: __('Varsayılan sayfa düzenleyiciye yüklendi. Kaydedene kadar sunucuda değişiklik olmaz.'));
    }

    public function save(NoneCore $core): void
    {
        $this->validate(['html' => ['required', 'string', 'max:262144']], [], ['html' => __('sayfa')]);
        try {
            $r = $core->call('pages.set', ['name' => $this->name, 'html' => $this->html, 'apply_existing' => $this->name === 'welcome' && $this->applyExisting], timeout: 300);
            $msg = __('Sayfa kaydedildi ve sunucuda yayında.');
            if (($r['updated_sites'] ?? 0) > 0) {
                $msg .= ' '.__(':n sitenin karşılama sayfası güncellendi.', ['n' => $r['updated_sites']]);
            }
            $this->dispatch('toast', type: 'ok', message: $msg);
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function resetPage(NoneCore $core): void
    {
        $this->confirmReset = false;
        try {
            $core->call('pages.set', ['name' => $this->name, 'html' => '', 'apply_existing' => $this->name === 'welcome' && $this->applyExisting], timeout: 300);
            $this->dispatch('toast', type: 'ok', message: __('Sayfa varsayılana döndü.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
        $this->html = $this->pages[$this->name]['html'] ?? '';
        $this->view = 'edit';
    }

    /** Önizleme için SSI değişkenlerini örnek değerlerle doldurur */
    public static function sample(string $html, string $name): string
    {
        $host = $name === 'no-site' ? gethostname() : 'ornek-site.com';
        $status = $name === '50x' ? '502' : ($name === 'panel-down' ? '502' : '404');
        $html = preg_replace('/<!--#\s*echo\s+var="host"[^>]*-->/', e($host), $html);
        $html = preg_replace('/<!--#\s*echo\s+var="status"[^>]*-->/', $status, $html);

        return str_replace('{{alan_adi}}', 'ornek-site.com', $html);
    }

    public function render()
    {
        $p = $this->pages[$this->name] ?? null;
        $src = match ($this->view) {
            'current' => $p['html'] ?? '',
            'default' => $p['default'] ?? '',
            default => $this->html,
        };

        return view('livewire.server.pages', [
            'labels' => self::LABELS,
            'preview' => self::sample($src, $this->name),
            'cur' => $p,
            'dirty' => $p && $this->html !== $p['html'],
        ]);
    }
}
