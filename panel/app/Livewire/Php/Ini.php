<?php

namespace App\Livewire\Php;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('php.ini ayarları')]
class Ini extends Component
{
    #[Url(as: 'surum')]
    public string $version = '';

    #[Url(as: 'mod', except: 'form')]
    public string $mode = 'form'; // form | text

    // Metin düzenleyici
    public string $raw = '';
    public string $rawSha = '';
    public string $rawPath = '';
    public array $backups = [];
    public array $overridden = [];
    public bool $confirmRaw = false;
    public array $diff = ['added' => 0, 'removed' => 0];
    public ?string $restoring = null;
    public ?string $rawError = null;

    public array $installed = [];
    public array $settings = [];   // NoneCore'dan: key → [kind, value, override, available]
    public array $form = [];       // key → değer (formda)
    public ?string $error = null;

    /** Ekranda gruplama, Türkçe ad ve açıklama */
    public const GROUPS = [
        'Kaynaklar' => [
            'memory_limit' => ['Bellek sınırı', 'Bir PHP isteğinin kullanabileceği en fazla bellek (ör. 256M). Hesabın RAM sınırı yine de geçerlidir.'],
            'max_execution_time' => ['En uzun çalışma süresi', 'Saniye. 0 sınırsız demektir; önerilmez.'],
            'max_input_time' => ['Girdi okuma süresi', 'Saniye. -1 = max_execution_time ile aynı.'],
            'max_input_vars' => ['En fazla form alanı', 'Büyük formlar ve WooCommerce varyasyonları için artırılabilir.'],
            'default_socket_timeout' => ['Bağlantı zaman aşımı', 'Saniye. Dış servislere yapılan istekler için.'],
        ],
        'Dosya yükleme' => [
            'upload_max_filesize' => ['En büyük dosya', 'Tek dosyanın en büyük boyutu (ör. 64M).'],
            'post_max_size' => ['En büyük istek', 'Dosya boyutundan büyük ya da eşit olmalı.'],
            'max_file_uploads' => ['Aynı anda dosya sayısı', 'Bir istekte yüklenebilecek dosya sayısı.'],
        ],
        'Hatalar' => [
            'display_errors' => ['Hataları ekranda göster', 'Canlı sitelerde kapalı olmalı; hatalar hesabın logs/php-error.log dosyasına yazılır.'],
            'log_errors' => ['Hataları kaydet', 'Açık kalması önerilir.'],
        ],
        'Önbellek (OPcache)' => [
            'opcache.enable' => ['OPcache', 'Derlenmiş kodu bellekte tutar; siteleri belirgin hızlandırır.'],
            'opcache.memory_consumption' => ['OPcache belleği', 'MB. Çok sayıda site varsa artır.'],
            'opcache.max_accelerated_files' => ['Önbellekteki en fazla dosya', 'Büyük uygulamalar (Magento, Laravel) için 20000+.'],
            'opcache.validate_timestamps' => ['Dosya değişikliklerini izle', 'Kapatılırsa kod değişiklikleri PHP yeniden yüklenene kadar görünmez.'],
            'opcache.revalidate_freq' => ['Değişiklik kontrol aralığı', 'Saniye.'],
            'realpath_cache_size' => ['Yol önbelleği', 'ör. 4M'],
        ],
        'Diğer' => [
            'date.timezone' => ['Saat dilimi', 'PHP tarih işlevlerinin varsayılan saat dilimi.'],
            'session.gc_maxlifetime' => ['Oturum ömrü', 'Saniye. Kullanıcı bu süre işlem yapmazsa oturumu silinebilir.'],
            'allow_url_fopen' => ['URL ile dosya açma', 'file_get_contents("https://…") gibi kullanımlar için gerekir.'],
            'short_open_tag' => ['Kısa açılış etiketi (<?)', 'Yalnızca eski kodlar için açılmalı.'],
            'zlib.output_compression' => ['Çıktı sıkıştırma', 'nginx zaten sıkıştırdığı için genelde kapalı kalır.'],
        ],
    ];

    public function mount(NoneCore $core): void
    {
        try {
            $this->installed = collect($core->call('php.versions', timeout: 90)['versions'] ?? [])->where('installed', true)->pluck('version')->values()->all();
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
        if (! in_array($this->version, $this->installed, true)) {
            $this->version = $this->installed[0] ?? '';
        }
        $this->load($core);
    }

    public function updatedVersion(): void
    {
        $this->resetErrorBag();
        $this->load(app(NoneCore::class));
    }

    public function updatedMode(): void
    {
        $this->load(app(NoneCore::class));
    }

    public function load(NoneCore $core): void
    {
        if (! $this->version) {
            return;
        }
        if ($this->mode === 'text') {
            $this->loadRaw($core);

            return;
        }
        try {
            $r = $core->call('php.ini.get', ['version' => $this->version], timeout: 30);
            $this->settings = collect($r['settings'])->keyBy('key')->all();
            $this->form = collect($this->settings)->map(fn ($s) => $s['value'])->all();
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function loadRaw(NoneCore $core): void
    {
        try {
            $r = $core->call('php.ini.raw.get', ['version' => $this->version], timeout: 30);
            $this->raw = $r['content'];
            $this->rawSha = $r['sha256'];
            $this->rawPath = $r['path'];
            $this->backups = $r['backups'];
            $this->overridden = $r['overridden'];
            $this->rawError = null;
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    /** Kaydetmeden önce kaç satırın değiştiğini göster */
    public function askSaveRaw(NoneCore $core): void
    {
        $this->rawError = null;
        if (strlen($this->raw) > 512 * 1024) {
            $this->rawError = __('Dosya 512 KB\'ı aşamaz.');

            return;
        }
        try {
            $cur = $core->call('php.ini.raw.get', ['version' => $this->version], timeout: 30)['content'];
        } catch (NoneCoreException $e) {
            $this->rawError = $e->getMessage();

            return;
        }
        $old = explode("\n", str_replace("\r\n", "\n", $cur));
        $new = explode("\n", str_replace("\r\n", "\n", $this->raw));
        $count = fn ($a, $b) => array_sum(array_map(fn ($n, $k) => max(0, $n - ($b[$k] ?? 0)), array_count_values($a), array_keys(array_count_values($a))));
        $this->diff = ['added' => $count($new, array_count_values($old)), 'removed' => $count($old, array_count_values($new))];
        if (! $this->diff['added'] && ! $this->diff['removed']) {
            $this->dispatch('toast', type: 'ok', message: __('Değişiklik yok.'));

            return;
        }
        $this->confirmRaw = true;
    }

    public function saveRaw(NoneCore $core): void
    {
        $this->confirmRaw = false;
        try {
            $r = $core->call('php.ini.raw.set', ['version' => $this->version, 'content' => $this->raw, 'base_sha256' => $this->rawSha], timeout: 60);
            if ($r['changed'] ?? false) {
                $this->dispatch('toast', type: 'ok', message: __('php.ini kaydedildi; PHP :version kullanan siteler yeniden yüklendi. Önceki hali yedeklendi.', ['version' => $this->version]));
            }
            $this->loadRaw($core);
        } catch (NoneCoreException $e) {
            // dosya kaydedilmedi: düzenleyicideki metin korunur, kullanıcı düzeltebilir
            $this->rawError = $e->getMessage();
        }
    }

    public function askRestore(string $name): void
    {
        $this->restoring = collect($this->backups)->firstWhere('name', $name) ? $name : null;
    }

    public function restore(NoneCore $core): void
    {
        $name = $this->restoring;
        $this->restoring = null;
        try {
            $core->call('php.ini.raw.restore', ['version' => $this->version, 'backup' => $name], timeout: 60);
            $this->dispatch('toast', type: 'ok', message: __('Yedek geri yüklendi. Geri yüklemeden önceki hal de yedeklendi.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->loadRaw($core);
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        $changed = [];
        foreach ($this->form as $k => $v) {
            if (isset($this->settings[$k]) && (string) $v !== (string) $this->settings[$k]['value']) {
                $changed[$k] = (string) $v;
            }
        }
        if (! $changed) {
            $this->dispatch('toast', type: 'ok', message: __('Değişiklik yok.'));

            return;
        }
        $this->apply($core, $changed, __(':n ayar kaydedildi; PHP :v kullanan siteler yeniden yüklendi.', ['n' => count($changed), 'v' => $this->version]));
    }

    /** Panelin yazdığı değeri kaldırır: PHP'nin kendi php.ini değerine döner */
    public function resetKey(NoneCore $core, string $key): void
    {
        $this->apply($core, [$key => ''], __(':key varsayılana döndü.', ['key' => $key]));
    }

    private function apply(NoneCore $core, array $settings, string $ok): void
    {
        try {
            $core->call('php.ini.set', ['version' => $this->version, 'settings' => $settings], timeout: 60);
            $this->dispatch('toast', type: 'ok', message: $ok);
            $this->load($core);
        } catch (NoneCoreException $e) {
            // "memory_limit: ..." biçimindeki hatayı ilgili alana bağla
            $key = collect(array_keys($settings))->first(fn ($k) => str_contains($e->getMessage(), $k));
            $key ? $this->addError('form.'.$key, preg_replace('/^[a-z._]+: /', '', $e->getMessage())) : $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.php.ini');
    }
}
