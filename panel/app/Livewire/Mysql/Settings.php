<?php

namespace App\Livewire\Mysql;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** MariaDB ayarları ve performans profilleri (karar #72). Kaydetmek MariaDB'yi yeniden başlatır. */
#[Layout('layouts::app')]
class Settings extends Component
{
    public const HELP = [
        'innodb_buffer_pool_size' => ['Tampon havuzu', 'Tablo ve indekslerin bellekte tutulan kısmı. Performansı en çok etkileyen ayar; web ve PHP de aynı sunucuda çalıştığı için RAM\'in tamamı verilmez.'],
        'max_connections' => ['En fazla bağlantı', 'Aynı anda açık bağlantı sınırı. Her hesap kullanıcısı ayrıca en fazla 40 bağlantı açabilir.'],
        'innodb_log_file_size' => ['Günlük dosyası boyutu', 'Yoğun yazma yapan sitelerde büyütmek yazmayı hızlandırır; çökme sonrası açılışı biraz uzatır.'],
        'innodb_flush_log_at_trx_commit' => ['Diske yazma sıklığı', '1: her işlemde (en güvenli). 2: saniyede bir (daha hızlı; sunucu aniden kapanırsa son 1 saniyedeki işlemler kaybolabilir). 0 önerilmez.'],
        'tmp_table_size' => ['Geçici tablo (bellek)', 'Sıralama ve gruplama için bellekte açılan geçici tabloların sınırı; aşılırsa diske yazılır. max_heap_table_size ile aynı tutulmalı.'],
        'max_heap_table_size' => ['Bellek tablosu sınırı', 'MEMORY tablolarının ve geçici tabloların üst sınırı.'],
        'table_open_cache' => ['Açık tablo önbelleği', 'Çok sayıda tablosu olan sitelerde (WordPress çoklu site, Magento) artırılır.'],
        'thread_cache_size' => ['İş parçacığı önbelleği', 'Kapanan bağlantıların iş parçacıkları yeniden kullanılır; çok kısa bağlantılarda yükü azaltır.'],
        'max_allowed_packet' => ['En büyük paket', 'Tek sorgu ya da satırın en büyük boyutu. Büyük içe aktarımlarda ve BLOB alanlarında hata alınırsa artırılır.'],
        'wait_timeout' => ['Boşta bağlantı süresi', 'Saniye. Kullanılmayan bağlantı bu süre sonra kapatılır; kapanmayan bağlantıların birikmesini önler.'],
        'slow_query_log' => ['Yavaş sorgu günlüğü', 'Uzun süren sorgular kaydedilir; yavaşlığın kaynağını bulmak için.'],
        'long_query_time' => ['Yavaş sorgu eşiği', 'Saniye. Bundan uzun süren sorgular yavaş sorgu günlüğüne yazılır.'],
    ];

    public array $data = [];
    public ?string $error = null;
    public string $profile = 'custom';
    public array $values = [];
    public bool $confirming = false;

    public function mount(NoneCore $core): void
    {
        $this->load($core);
        $this->profile = $this->data['profile'] ?: 'custom';
        $this->fill(['values' => $this->formValues()]);
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->data = $core->call('mysql.config');
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    /** Form: dosyadaki değer, yoksa çalışan değer */
    private function formValues(): array
    {
        $out = [];
        foreach (self::HELP as $k => $_) {
            $out[$k] = $this->data['file'][$k] ?? ($this->data['current'][$k] ?? '');
            if (($this->data['settings'] ? collect($this->data['settings'])->firstWhere('key', $k)['kind'] : '') === 'bool') {
                $out[$k] = in_array(strtoupper((string) $out[$k]), ['ON', '1'], true) ? 'ON' : 'OFF';
            }
        }

        return $out;
    }

    public function pick(string $p): void
    {
        if ($p !== 'custom' && isset($this->data['profiles'][$p])) {
            $this->values = array_merge($this->values, $this->data['profiles'][$p]);
        }
        $this->profile = $p;
        $this->resetErrorBag();
    }

    public function updatedValues(): void
    {
        $this->profile = 'custom';
    }

    public function ask(): void
    {
        $this->resetErrorBag();
        $this->confirming = true;
    }

    public function save(NoneCore $core): void
    {
        $this->confirming = false;
        @set_time_limit(300);
        try {
            $core->call('mysql.config.set', ['profile' => $this->profile, 'values' => $this->values], timeout: 240);
            $this->dispatch('toast', type: 'ok', message: __('MariaDB yeni ayarlarla yeniden başlatıldı.'));
            $this->load($core);
            $this->values = $this->formValues();
        } catch (NoneCoreException $e) {
            $this->addError('values', $e->getMessage());
            $this->load($core);
        }
    }

    public function render()
    {
        $st = $this->data['status'] ?? [];
        $req = max(1, $st['Innodb_buffer_pool_read_requests'] ?? 0);
        $tmp = max(1, $st['Created_tmp_tables'] ?? 0);

        return view('livewire.mysql.settings', [
            'hit' => isset($st['Innodb_buffer_pool_reads']) ? round(100 - 100 * $st['Innodb_buffer_pool_reads'] / $req, 2) : null,
            'tmpDisk' => isset($st['Created_tmp_disk_tables']) ? round(100 * $st['Created_tmp_disk_tables'] / $tmp, 1) : null,
            'st' => $st,
        ])->title(__('Ayarlar ve performans profilleri'));
    }
}
