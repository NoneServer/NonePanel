<?php

namespace App\Livewire\Files;

use App\Models\Account;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Dosya yöneticisi (karar #93). Root bir hesap seçip onun ana klasöründe çalışır; tüm işlemler NoneCore'da
 * hesap kullanıcısının kimliğiyle yapılır (izinleri çekirdek denetler, yol ana klasörün dışına çıkamaz).
 * Müşteri paneli bu bileşenin alt sınıfını kullanır (Customer\Files): hesap her zaman oturumdaki hesap.
 */
#[Layout('layouts::app')]
class Manager extends Component
{
    #[Url(as: 'hesap', except: '')]
    public string $account = '';

    #[Url(as: 'yol', except: '', history: true)] // tarayıcının geri/ileri düğmesi klasörler arasında gezer
    public string $path = '';

    public array $entries = [];
    public bool $more = false;
    public ?string $error = null;
    public array $selected = [];
    public string $q = '';
    public bool $hidden = true;

    public ?string $modal = null; // mkdir | newfile | rename | move | copy | delete | chmod | compress | extract
    public string $mName = '';
    public string $mTarget = '';
    public string $mMode = '';
    public string $mFormat = 'zip';
    public bool $mOverwrite = false;
    public bool $mOffer = false; // yüklemenin ardından kendiliğinden açılan arşiv penceresi
    public array $mItems = [];

    // düzenleyici
    public ?string $editPath = null;
    public string $content = '';
    public int $editMtime = 0;
    public bool $dirty = false;

    public function mount(NoneCore $core): void
    {
        $this->path = $this->clean($this->path);
        if ($this->account !== '' && ! $this->accountExists($this->account)) {
            $this->account = '';
        }
        if ($this->account !== '') {
            $this->load($core);
        }
    }

    protected function accountExists(string $a): bool
    {
        return Account::where('username', $a)->exists();
    }

    public function clean(string $p): string
    {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $p)) as $s) {
            if ($s === '' || $s === '.') {
                continue;
            }
            if ($s === '..') {
                array_pop($parts);

                continue;
            }
            $parts[] = $s;
        }

        return implode('/', $parts);
    }

    public function join(string $name): string
    {
        return $this->clean($this->path.'/'.$name);
    }

    public function load(NoneCore $core): void
    {
        if ($this->account === '') {
            return;
        }
        try {
            $r = $core->call('files.list', ['username' => $this->account, 'path' => $this->path], timeout: 60);
            $this->entries = collect($r['entries'] ?? [])
                ->sortBy(fn ($e) => [($e['type'] === 'dir' || ($e['to_dir'] ?? false)) ? 0 : 1, mb_strtolower($e['name'])])
                ->values()->all();
            $this->more = (bool) ($r['more'] ?? false);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->entries = [];
            $this->error = $e->getMessage();
        }
        $names = array_column($this->entries, 'name');
        $this->selected = array_values(array_intersect($this->selected, $names));
    }

    public function updatedAccount(NoneCore $core): void
    {
        if (! $this->accountExists($this->account)) {
            $this->account = '';
        }
        $this->path = '';
        $this->selected = [];
        $this->load($core);
    }

    /** geri/ileri düğmesiyle adres değişince */
    public function updatedPath(NoneCore $core): void
    {
        $this->path = $this->clean($this->path);
        $this->selected = [];
        $this->q = '';
        $this->load($core);
    }

    public function go(NoneCore $core, string $path): void
    {
        $this->path = $this->clean($path);
        $this->selected = [];
        $this->q = '';
        $this->load($core);
    }

    public function up(NoneCore $core): void
    {
        $this->go($core, dirname('/'.$this->path));
    }

    private function entry(string $name): ?array
    {
        return collect($this->entries)->firstWhere('name', $name);
    }

    public function openItem(NoneCore $core, string $name): void
    {
        $e = $this->entry($name);
        if (! $e) {
            return;
        }
        if ($e['type'] === 'dir' || ($e['to_dir'] ?? false)) {
            $this->go($core, $this->join($name));

            return;
        }
        if ($e['type'] === 'link' && ($e['broken'] ?? false)) {
            $this->dispatch('toast', type: 'error', message: __('Bu bağlantı ana klasörün dışını ya da olmayan bir öğeyi gösteriyor.'));

            return;
        }
        $this->edit($core, $name);
    }

    public function edit(NoneCore $core, string $name): void
    {
        $p = $this->join($name);
        try {
            $r = $core->call('files.read', ['username' => $this->account, 'path' => $p], timeout: 60);
            $this->editPath = $p;
            $this->content = $r['content'];
            $this->editMtime = (int) $r['mtime'];
            $this->dirty = false;
        } catch (NoneCoreException $e) {
            if (in_array($e->errorCode, ['binary', 'too_large'], true)) {
                $this->download($core, $name);

                return;
            }
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function save(NoneCore $core, bool $force = false): void
    {
        if (! $this->editPath) {
            return;
        }
        try {
            $r = $core->call('files.write', ['username' => $this->account, 'path' => $this->editPath, 'content' => $this->content,
                'mtime' => $force ? 0 : $this->editMtime], timeout: 60);
            $this->editMtime = (int) ($r['mtime'] ?? 0);
            $this->dirty = false;
            $this->dispatch('toast', type: 'ok', message: __('Kaydedildi.'));
            $this->load($core);
        } catch (NoneCoreException $e) {
            if ($e->errorCode === 'changed') {
                $this->modal = 'conflict';

                return;
            }
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function closeEditor(): void
    {
        $this->editPath = null;
        $this->content = '';
        $this->modal = null;
    }

    public function download(NoneCore $core, string $name): void
    {
        try {
            $r = $core->call('files.download', ['username' => $this->account, 'path' => $this->join($name)], timeout: 600);
            $downs = session('np-down', []);
            $downs = array_slice($downs, -19, null, true);
            $downs[$r['token']] = ['name' => $r['name']];
            session(['np-down' => $downs]);
            $this->dispatch('np-go', url: $this->downloadUrl($r['token'])); // CSP: $this->js() eval ister (#108)
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    protected function downloadUrl(string $token): string
    {
        return route('files.download', ['token' => $token]);
    }

    /** yükleme bitince: yüklenenler arasında arşiv varsa açma penceresi (dosya listede olmalı) */
    public function offerExtract(string $name): void
    {
        if (! $this->isArchive($name) || ! $this->entry($name)) {
            return;
        }
        $this->open('extract', $name);
        $this->mOffer = true;
    }

    public function open(string $modal, string $name = ''): void
    {
        $this->resetErrorBag();
        $this->mOffer = false;
        $items = $name !== '' ? [$name] : $this->selected;
        $this->mItems = array_values($items);
        $this->mName = '';
        $this->mTarget = $this->path;
        $this->mOverwrite = false;
        switch ($modal) {
            case 'rename':
                $this->mName = $items[0] ?? '';
                break;
            case 'chmod':
                $this->mMode = ltrim($this->entry($items[0] ?? '')['mode'] ?? '0644', '0') ?: '0';
                break;
            case 'compress':
                $this->mName = (count($items) === 1 ? preg_replace('/\.(zip|tar\.gz|tgz)$/i', '', $items[0]) : 'arsiv').'.zip';
                $this->mFormat = 'zip';
                break;
            case 'extract':
                $this->mTarget = $this->path;
                break;
        }
        if (in_array($modal, ['rename', 'move', 'copy', 'delete', 'chmod', 'compress', 'extract'], true) && ! $this->mItems) {
            return;
        }
        $this->modal = $modal;
    }

    public function closeModal(): void
    {
        $this->modal = null;
    }

    private function run(NoneCore $core, string $op, array $params, string $ok, int $timeout = 600): bool
    {
        try {
            $core->call($op, ['username' => $this->account] + $params, timeout: $timeout);
            $this->modal = null;
            $this->dispatch('toast', type: 'ok', message: $ok);
            $this->load($core);

            return true;
        } catch (NoneCoreException $e) {
            $this->addError('modal', $e->getMessage());

            return false;
        }
    }

    public function submit(NoneCore $core): void
    {
        $this->resetErrorBag();
        $name = trim($this->mName);
        $first = $this->mItems[0] ?? '';
        if (in_array($this->modal, ['mkdir', 'newfile', 'rename', 'compress'], true)
            && ($name === '' || $name === '.' || $name === '..' || str_contains($name, '/') || strlen($name) > 255)) {
            $this->addError('modal', __('Geçerli bir ad yaz (eğik çizgi içeremez).'));

            return;
        }
        switch ($this->modal) {
            case 'mkdir':
                $this->run($core, 'files.mkdir', ['path' => $this->join($name)], __(':n klasörü oluşturuldu.', ['n' => $name]));
                break;
            case 'newfile':
                if ($this->run($core, 'files.write', ['path' => $this->join($name), 'content' => '', 'new' => true], __(':n oluşturuldu.', ['n' => $name]))) {
                    $this->edit($core, $name);
                }
                break;
            case 'rename':
                $this->run($core, 'files.rename', ['path' => $this->join($first), 'to' => $this->join($name)], __('Yeniden adlandırıldı.'));
                break;
            case 'move':
            case 'copy':
                $target = $this->clean($this->mTarget);
                $move = $this->modal === 'move';
                $done = 0;
                foreach ($this->mItems as $i) {
                    try {
                        $core->call($move ? 'files.rename' : 'files.copy', ['username' => $this->account, 'path' => $this->join($i),
                            'to' => $this->clean($target.'/'.$i)], timeout: 1800);
                        $done++;
                    } catch (NoneCoreException $e) {
                        $this->addError('modal', $e->getMessage());
                        break;
                    }
                }
                $this->load($core);
                if ($done) {
                    $this->dispatch('toast', type: 'ok', message: $move ? __(':n öğe taşındı.', ['n' => $done]) : __(':n öğe kopyalandı.', ['n' => $done]));
                }
                if (! $this->getErrorBag()->has('modal')) {
                    $this->modal = null;
                    $this->selected = [];
                }
                break;
            case 'delete':
                if ($this->run($core, 'files.delete', ['paths' => array_map(fn ($i) => $this->join($i), $this->mItems)],
                    __(':n öğe silindi.', ['n' => count($this->mItems)]), 1800)) {
                    $this->selected = [];
                }
                break;
            case 'chmod':
                $this->run($core, 'files.chmod', ['path' => $this->join($first), 'mode' => trim($this->mMode)], __('İzinler güncellendi.'));
                break;
            case 'compress':
                $fmt = $this->mFormat === 'tar.gz' ? 'tar.gz' : 'zip';
                if ($fmt === 'tar.gz' && ! str_ends_with($name, '.tar.gz')) {
                    $name = preg_replace('/\.zip$/i', '', $name).'.tar.gz';
                }
                $this->run($core, 'files.compress', ['paths' => array_map(fn ($i) => $this->join($i), $this->mItems), 'to' => $this->join($name), 'format' => $fmt],
                    __(':n oluşturuldu.', ['n' => $name]), 1800);
                break;
            case 'extract':
                $this->run($core, 'files.extract', ['path' => $this->join($first), 'to' => $this->clean($this->mTarget), 'overwrite' => $this->mOverwrite],
                    __('Arşiv açıldı.'), 1800);
                break;
        }
    }

    public function isArchive(string $name): bool
    {
        return (bool) preg_match('/\.(zip|tar|tar\.gz|tgz)$/i', $name);
    }

    protected function accounts(): array
    {
        return Account::orderBy('username')->pluck('username')->all();
    }

    protected function uploadUrl(): string
    {
        return route('files.upload');
    }

    public function render()
    {
        $list = collect($this->entries)
            ->when(! $this->hidden, fn ($c) => $c->reject(fn ($e) => str_starts_with($e['name'], '.')))
            ->when($this->q !== '', fn ($c) => $c->filter(fn ($e) => str_contains(mb_strtolower($e['name']), mb_strtolower($this->q))))
            ->values();

        return view('livewire.files.manager', [
            'list' => $list,
            'accounts' => $this->accounts(),
            'uploadUrl' => $this->uploadUrl(),
            'isUser' => \App\Support\Panel::isUser(),
        ])->title(__('Dosya yöneticisi'));
    }
}
