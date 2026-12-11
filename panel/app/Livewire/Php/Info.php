<?php

namespace App\Livewire\Php;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** PHP bilgisi (phpinfo karşılığı, karar #84): kurulu sürümün yapılandırması, eklentileri, hesap havuz ayarları. */
#[Layout('layouts::app')]
class Info extends Component
{
    #[Url(as: 'surum')]
    public string $version = '';
    #[Url(as: 'ara')]
    public string $q = '';
    public array $versions = [];
    public array $info = [];
    public ?string $error = null;
    public bool $onlyChanged = false;

    public const KEY = ['memory_limit', 'upload_max_filesize', 'post_max_size', 'max_execution_time', 'max_input_time', 'max_input_vars', 'date.timezone', 'display_errors', 'error_reporting', 'short_open_tag', 'allow_url_fopen', 'session.gc_maxlifetime', 'opcache.memory_consumption', 'opcache.jit'];

    public function mount(NoneCore $core): void
    {
        try {
            $this->versions = collect($core->call('php.versions', timeout: 30)['versions'] ?? [])->where('installed', true)->pluck('version')->values()->all();
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();

            return;
        }
        if (! in_array($this->version, $this->versions, true)) {
            $this->version = $this->versions[0] ?? '';
        }
        $this->load($core);
    }

    public function updatedVersion(NoneCore $core): void
    {
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        if ($this->version === '') {
            return;
        }
        try {
            $this->info = $core->call('php.info', ['version' => $this->version], timeout: 60);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->info = [];
            $this->error = $e->getMessage();
        }
    }

    public function render()
    {
        $q = mb_strtolower(trim($this->q));
        $ini = collect($this->info['ini'] ?? [])
            ->when($this->onlyChanged, fn ($c) => $c->filter(fn ($v) => $v['local'] !== $v['global']))
            ->when($q !== '', fn ($c) => $c->filter(fn ($v, $k) => str_contains(mb_strtolower($k.' '.$v['local']), $q)));
        $exts = collect($this->info['extensions'] ?? [])->sortBy(fn ($e) => mb_strtolower($e), SORT_NATURAL)->values()
            ->when($q !== '', fn ($c) => $c->filter(fn ($e) => str_contains(mb_strtolower($e), $q))->values());

        return view('livewire.php.info', ['ini' => $ini, 'exts' => $exts])->title(__('PHP bilgisi'));
    }
}
