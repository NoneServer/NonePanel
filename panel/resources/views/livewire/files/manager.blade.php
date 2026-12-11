@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $hb = function ($n) { $n = (int) $n; return $n >= 1073741824 ? number_format($n / 1073741824, 1, ',', '.').' GB' : ($n >= 1048576 ? number_format($n / 1048576, 1, ',', '.').' MB' : ($n >= 1024 ? number_format($n / 1024, 1, ',', '.').' KB' : $n.' B')); };
    $fmt = fn ($t) => \Illuminate\Support\Carbon::createFromTimestamp($t)->timezone(config('app.timezone'))->translatedFormat('j M Y H:i');
    $modalC = 'np-rise w-full rounded-3xl border p-7';
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $scrim = 'fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[10vh]';
    $crumbs = $path === '' ? [] : explode('/', $path);
    $nsel = count($selected);
    $titles = ['mkdir' => __('Yeni klasör'), 'newfile' => __('Yeni dosya'), 'rename' => __('Yeniden adlandır'), 'move' => __('Taşı'), 'copy' => __('Kopyala'),
        'delete' => __('Sil'), 'chmod' => __('İzinler'), 'compress' => __('Arşivle'), 'extract' => __('Arşivi aç')];
@endphp
<div class="flex flex-col gap-5" x-data="{
        cfg: { url: @js($uploadUrl), account: @js($account), chunk: {{ \App\Http\Controllers\FileTransferController::CHUNK }} },
        items: [], busy: false, drag: false, overwrite: false, n: 0,
        add(files) {
            for (const f of files) this.items.push({ key: ++this.n, file: f, name: f.name, pct: 0, done: false, error: '' });
            if (!this.busy) this.next();
        },
        async next() {
            const it = this.items.find(i => !i.done && !i.error);
            if (!it) { this.busy = false; this.$wire.load(); return; }
            this.busy = true;
            const path = this.$wire.path, f = it.file, csrf = document.querySelector('meta[name=csrf-token]').content;
            let id = null, offset = 0;
            try {
                do {
                    const fd = new FormData();
                    if (id) fd.append('id', id);
                    fd.append('offset', offset); fd.append('total', f.size); fd.append('name', f.name); fd.append('path', path);
                    fd.append('account', this.cfg.account); fd.append('overwrite', this.overwrite ? 1 : 0);
                    if (f.size) fd.append('chunk', f.slice(offset, offset + this.cfg.chunk), 'chunk');
                    const r = await fetch(this.cfg.url, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, credentials: 'same-origin' });
                    let j = {}; try { j = await r.json() } catch (e) {}
                    if (!r.ok || !j.ok) throw new Error(j.message || 'HTTP ' + r.status);
                    id = j.id || id; offset = j.have ?? f.size;
                    it.pct = f.size ? Math.min(100, Math.round(offset / f.size * 100)) : 100;
                    if (j.done) { it.done = true; it.pct = 100; }
                } while (!it.done);
            } catch (e) { it.error = e.message; }
            this.next();
        },
    }"
     x-on:dragover.prevent="drag = true" x-on:dragleave.self="drag = false" x-on:drop.prevent="drag = false; add($event.dataTransfer.files)">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Dosya yöneticisi') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ $isUser ? __('Sitenin dosyaları. Düzenle, yükle, indir, arşivle ya da arşiv aç; tüm işlemler hesabının izinleriyle yapılır.') : __('Seçtiğin hesabın dosyaları. İşlemler o hesabın kullanıcısıyla yapılır; ana klasörün dışına çıkılamaz.') }}</p>
        </div>
        @unless ($isUser)
            <select wire:model.live="account" class="np-input max-w-[240px]" aria-label="{{ __('Hesap') }}">
                <option value="">{{ __('Hesap seç…') }}</option>
                @foreach ($accounts as $a)<option value="{{ $a }}">{{ $a }}</option>@endforeach
            </select>
        @endunless
    </section>

    @if ($account === '')
        <div class="np-card flex flex-col items-center gap-2 py-14 text-center">
            <span class="np-muted"><x-icon name="folder" :size="32" /></span>
            <h2 class="text-lg font-bold">{{ __('Bir hesap seç') }}</h2>
            <p class="max-w-[440px] text-sm np-muted">{{ __('Dosya yöneticisi her zaman tek bir hesabın ana klasöründe çalışır.') }}</p>
        </div>
    @else
        {{-- araç çubuğu --}}
        <section class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="open('mkdir')" class="np-btn inline-flex items-center gap-2 !py-2 text-[13px]"><x-icon name="folder" :size="15" />{{ __('Yeni klasör') }}</button>
            <button type="button" wire:click="open('newfile')" class="np-btn inline-flex items-center gap-2 !py-2 text-[13px]"><x-icon name="plus" :size="15" />{{ __('Yeni dosya') }}</button>
            <label class="np-btn np-btn-primary inline-flex cursor-pointer items-center gap-2 !py-2 text-[13px]"><x-icon name="external" :size="15" />{{ __('Yükle') }}
                <input type="file" multiple class="sr-only" x-on:change="add($event.target.files); $event.target.value = ''"></label>
            <span class="mx-1 h-6 w-px" style="background:var(--border)"></span>
            @if ($nsel)
                <span class="text-[13px] font-semibold">{{ __(':n seçili', ['n' => $nsel]) }}</span>
                @if ($nsel === 1)<button type="button" wire:click="open('rename')" class="np-btn !py-2 text-[13px]">{{ __('Yeniden adlandır') }}</button>@endif
                <button type="button" wire:click="open('move')" class="np-btn !py-2 text-[13px]">{{ __('Taşı') }}</button>
                <button type="button" wire:click="open('copy')" class="np-btn !py-2 text-[13px]">{{ __('Kopyala') }}</button>
                <button type="button" wire:click="open('compress')" class="np-btn !py-2 text-[13px]">{{ __('Arşivle') }}</button>
                @if ($nsel === 1)<button type="button" wire:click="open('chmod')" class="np-btn !py-2 text-[13px]">{{ __('İzinler') }}</button>@endif
                <button type="button" wire:click="open('delete')" class="np-btn inline-flex items-center gap-2 !py-2 text-[13px]"><x-icon name="trash" :size="14" />{{ __('Sil') }}</button>
            @else
                <span class="text-[13px] np-muted">{{ __('Öğe seçerek taşı, kopyala, arşivle ya da sil.') }}</span>
            @endif
            <div class="ml-auto flex items-center gap-2">
                <label class="flex cursor-pointer items-center gap-2 whitespace-nowrap text-[13px] np-muted"><input type="checkbox" wire:model.live="hidden">{{ __('Gizli dosyalar') }}</label>
                <input type="search" wire:model.live.debounce.250ms="q" class="np-input !py-2 text-[13px]" placeholder="{{ __('Bu klasörde ara') }}" aria-label="{{ __('Bu klasörde ara') }}">
                <button type="button" wire:click="load" class="np-btn !py-2" aria-label="{{ __('Yenile') }}"><x-icon name="refresh" :size="15" /></button>
            </div>
        </section>

        {{-- konum --}}
        <nav class="flex flex-wrap items-center gap-1 text-sm" aria-label="{{ __('Konum') }}">
            <button type="button" wire:click="go('')" class="rounded-lg px-2 py-1 font-mono font-semibold hover:underline">~{{ $isUser ? '' : '/'.$account }}</button>
            @foreach ($crumbs as $i => $c)
                <span class="np-muted">/</span>
                <button type="button" wire:click="go(@js(implode('/', array_slice($crumbs, 0, $i + 1))))" class="rounded-lg px-1.5 py-1 font-mono hover:underline">{{ $c }}</button>
            @endforeach
        </nav>

        {{-- yüklemeler --}}
        <template x-if="items.length">
            <section class="np-card flex flex-col gap-2 !p-4" aria-live="polite">
                <div class="flex items-center gap-3 text-[13px]">
                    <span class="font-semibold">{{ __('Yüklemeler') }}</span>
                    <label class="flex cursor-pointer items-center gap-2 np-muted"><input type="checkbox" x-model="overwrite">{{ __('Aynı adlı dosyaların üzerine yaz') }}</label>
                    <button type="button" class="ml-auto underline np-muted" x-show="!busy" x-on:click="items = []">{{ __('Temizle') }}</button>
                </div>
                <template x-for="it in items" :key="it.key">
                    <div class="flex items-center gap-3 text-[13px]">
                        <span class="min-w-0 flex-1 truncate font-mono" x-text="it.name"></span>
                        <span class="w-40 overflow-hidden rounded-full" style="background:var(--surface-2);height:6px"><span class="block h-full rounded-full" :style="`width:${it.pct}%;background:${it.error ? 'var(--accent)' : 'var(--success)'}`"></span></span>
                        <span class="w-56 truncate text-right" :style="it.error ? 'color:var(--accent-text)' : ''" x-text="it.error || (it.done ? @js(__('tamam')) : it.pct + '%')"></span>
                    </div>
                </template>
            </section>
        </template>
        <div x-show="drag" x-cloak class="pointer-events-none fixed inset-4 z-40 grid place-items-center rounded-3xl border-2 border-dashed text-lg font-bold" style="border-color:var(--accent);background:var(--scrim)">{{ __('Yüklemek için bırak') }}</div>

        @if ($error)
            <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div>
                @if ($path !== '')<button type="button" wire:click="go('')" class="np-btn ml-auto !py-1.5 text-[13px]">{{ __('Ana klasöre dön') }}</button>@endif</div>
        @endif

        <section class="np-card overflow-x-auto !p-0">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-[12px] np-muted">
                        <th class="w-10 py-3 pl-5"><input type="checkbox" aria-label="{{ __('Tümünü seç') }}" @checked($list->count() && $nsel === $list->count())
                            x-on:change="$wire.set('selected', $event.target.checked ? @js($list->pluck('name')->all()) : [])"></th>
                        <th class="py-3 pr-4 font-semibold">{{ __('Ad') }}</th>
                        <th class="py-3 pr-4 font-semibold">{{ __('Boyut') }}</th>
                        <th class="hidden py-3 pr-4 font-semibold sm:table-cell">{{ __('Değiştirilme') }}</th>
                        <th class="hidden py-3 pr-4 font-semibold sm:table-cell">{{ __('İzin') }}</th>
                        <th class="py-3 pr-5"></th>
                    </tr>
                </thead>
                <tbody wire:loading.class="opacity-60" wire:target="go,up,load,account">
                    @if ($path !== '')
                        <tr class="border-t" style="border-color:var(--border)"><td></td>
                            <td colspan="5" class="py-2.5"><button type="button" wire:click="up" class="inline-flex items-center gap-2 font-mono np-muted"><x-icon name="folder" :size="16" />..</button></td></tr>
                    @endif
                    @forelse ($list as $e)
                        @php $isDir = $e['type'] === 'dir' || ($e['to_dir'] ?? false); @endphp
                        <tr wire:key="f-{{ md5($path.'/'.$e['name']) }}" class="border-t" style="border-color:var(--border)">
                            <td class="py-2 pl-5"><input type="checkbox" wire:model.live="selected" value="{{ $e['name'] }}" aria-label="{{ __(':n seç', ['n' => $e['name']]) }}"></td>
                            <td class="max-w-[420px] py-2 pr-4">
                                <button type="button" wire:click="openItem(@js($e['name']))" class="inline-flex max-w-full items-center gap-2 text-left">
                                    <span class="shrink-0 {{ $isDir ? '' : 'np-muted' }}" style="{{ $isDir ? 'color:var(--warning)' : '' }}"><x-icon :name="$isDir ? 'folder' : 'list'" :size="16" /></span>
                                    <span class="truncate font-mono {{ $isDir ? 'font-semibold' : '' }}">{{ $e['name'] }}</span>
                                    @if ($e['type'] === 'link')<span class="shrink-0 text-[11px] np-muted" title="{{ $e['target'] ?? '' }}">→ {{ \Illuminate\Support\Str::limit($e['target'] ?? '', 30) }}@if ($e['broken'] ?? false) · {{ __('erişilemez') }}@endif</span>@endif
                                </button>
                            </td>
                            <td class="py-2 pr-4 text-[13px] np-muted">{{ $isDir ? '—' : $hb($e['size']) }}</td>
                            <td class="hidden py-2 pr-4 text-[13px] np-muted sm:table-cell">{{ $fmt($e['mtime']) }}</td>
                            <td class="hidden py-2 pr-4 font-mono text-[12px] np-muted sm:table-cell">{{ $e['mode'] }}</td>
                            <td class="py-2 pr-5 text-right">
                                <div class="inline-flex gap-1">
                                    @if (! $isDir && $e['type'] !== 'link')
                                        @if ($this->isArchive($e['name']))<button type="button" wire:click="open('extract', @js($e['name']))" class="np-btn !px-2.5 !py-1 text-[12px]">{{ __('Aç') }}</button>@endif
                                        <button type="button" wire:click="edit(@js($e['name']))" class="np-btn !px-2 !py-1" aria-label="{{ __(':n düzenle', ['n' => $e['name']]) }}"><x-icon name="edit" :size="14" /></button>
                                        <button type="button" wire:click="download(@js($e['name']))" class="np-btn !px-2 !py-1" aria-label="{{ __(':n indir', ['n' => $e['name']]) }}"><span class="inline-block rotate-90"><x-icon name="chevron" :size="14" /></span></button>
                                    @endif
                                    <button type="button" wire:click="open('delete', @js($e['name']))" class="np-btn !px-2 !py-1" aria-label="{{ __(':n sil', ['n' => $e['name']]) }}"><x-icon name="trash" :size="14" /></button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-12 text-center text-sm np-muted">{{ $q !== '' ? __('Eşleşen öğe yok.') : __('Bu klasör boş. Dosyaları buraya sürükleyip bırakabilirsin.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            @if ($more)<p class="border-t px-5 py-3 text-[13px] np-muted" style="border-color:var(--border)">{{ __('Klasörde çok fazla öğe var; ilk 10.000 tanesi gösteriliyor.') }}</p>@endif
        </section>
    @endif

    {{-- işlem pencereleri --}}
    @if ($modal && $modal !== 'conflict')
        <div class="{{ $scrim }}" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.closeModal()" wire:key="m-{{ $modal }}">
            <form wire:submit="submit" role="dialog" aria-modal="true" aria-labelledby="fm-title" class="{{ $modalC }} max-w-[520px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="fm-title" class="text-xl font-bold">{{ $titles[$modal] ?? '' }}</h2>
                @if (count($mItems) > 1 || in_array($modal, ['move', 'copy', 'delete', 'compress'], true))
                    <p class="mt-1 text-[13px] np-muted">{{ count($mItems) > 1 ? __(':n öğe', ['n' => count($mItems)]) : ($mItems[0] ?? '') }}</p>
                @endif
                <div class="mt-5 flex flex-col gap-3">
                    @if (in_array($modal, ['mkdir', 'newfile', 'rename', 'compress'], true))
                        <input wire:model="mName" class="np-input font-mono" autofocus spellcheck="false" aria-label="{{ __('Ad') }}"
                               placeholder="{{ $modal === 'mkdir' ? __('klasor-adi') : ($modal === 'newfile' ? 'index.php' : '') }}">
                    @endif
                    @if ($modal === 'compress')
                        <div class="flex gap-4 text-sm">
                            <label class="flex cursor-pointer items-center gap-2"><input type="radio" wire:model="mFormat" value="zip">zip</label>
                            <label class="flex cursor-pointer items-center gap-2"><input type="radio" wire:model="mFormat" value="tar.gz">tar.gz</label>
                        </div>
                    @endif
                    @if (in_array($modal, ['move', 'copy', 'extract'], true))
                        <label for="fm-target" class="text-[12px] font-semibold np-muted">{{ $modal === 'extract' ? __('Hangi klasöre açılsın') : __('Hedef klasör') }}</label>
                        <div class="flex items-center gap-1"><span class="font-mono np-muted">~/</span><input id="fm-target" wire:model="mTarget" class="np-input font-mono" spellcheck="false" placeholder="public_html"></div>
                        <span class="text-[12px] np-muted">{{ __('Ana klasöre göre yol. Klasör var olmalı.') }}</span>
                    @endif
                    @if ($modal === 'extract')
                        <label class="flex cursor-pointer items-center gap-2 text-sm"><input type="checkbox" wire:model="mOverwrite">{{ __('Aynı adlı dosyaların üzerine yaz') }}</label>
                        <p class="text-[12px] np-muted">{{ __('Arşivdeki sembolik bağlantılar ve klasör dışına çıkmaya çalışan girdiler atlanır.') }}</p>
                    @endif
                    @if ($modal === 'chmod')
                        <input wire:model="mMode" class="np-input font-mono" inputmode="numeric" maxlength="4" aria-label="{{ __('İzin') }}" placeholder="644">
                        <p class="text-[12px] np-muted">{{ __('Dosyalar için genelde 644, klasörler için 755. Başkalarının yazabileceği izinler (ör. 777) önerilmez.') }}</p>
                    @endif
                    @if ($modal === 'delete')
                        <div class="rounded-xl px-4 py-3 text-[13px]" style="background:var(--accent-soft);color:var(--accent-text)">{{ __('Seçilen öğeler ve klasörlerin içindeki her şey kalıcı olarak silinir. Bu geri alınamaz; yedeğin varsa oradan dönebilirsin.') }}</div>
                    @endif
                    {!! $err('modal') !!}
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="closeModal" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="submit">{{ $modal === 'delete' ? __('Kalıcı olarak sil') : __('Tamam') }}</button>
                </div>
            </form>
        </div>
    @endif

    {{-- düzenleyici --}}
    @if ($editPath)
        <div class="fixed inset-0 z-50 flex flex-col p-3 sm:p-6" style="background:var(--scrim)" wire:key="ed-{{ md5($editPath) }}"
             x-data="{ dirty: false, ask: false }" x-on:keydown.escape.window="if (!ask) { dirty ? ask = true : $wire.closeEditor() }">
            <div role="dialog" aria-modal="true" aria-labelledby="ed-title" class="np-rise flex min-h-0 flex-1 flex-col rounded-3xl border" style="{{ $mstyle }}">
                <div class="flex flex-wrap items-center gap-3 border-b px-5 py-3" style="border-color:var(--border)">
                    <h2 id="ed-title" class="min-w-0 flex-1 truncate font-mono text-sm font-semibold">~/{{ $editPath }}</h2>
                    <span class="text-[12px]" style="color:var(--warning)" x-show="dirty" x-cloak>{{ __('kaydedilmedi') }}</span>
                    <span class="hidden text-[12px] np-muted sm:inline">Ctrl+S</span>
                    <button type="button" class="np-btn !py-1.5 text-[13px]" x-on:click="dirty ? ask = true : $wire.closeEditor()">{{ __('Kapat') }}</button>
                    <button type="button" class="np-btn np-btn-primary !py-1.5 text-[13px]" x-on:click="$wire.save().then(() => dirty = false)" wire:loading.attr="disabled" wire:target="save">{{ __('Kaydet') }}</button>
                </div>
                <textarea wire:model="content" spellcheck="false" autocapitalize="off" autocomplete="off" wrap="off" aria-label="{{ __('Dosya içeriği') }}"
                          class="min-h-0 flex-1 resize-none rounded-b-3xl bg-transparent p-5 font-mono text-[13px] leading-[1.55] outline-none" style="tab-size:4"
                          x-on:input="dirty = true"
                          x-on:keydown.ctrl.s.prevent="$wire.save().then(() => dirty = false)" x-on:keydown.meta.s.prevent="$wire.save().then(() => dirty = false)"
                          x-on:keydown.tab.prevent="const t = $el, s = t.selectionStart; t.setRangeText('\t', s, t.selectionEnd, 'end'); dirty = true; t.dispatchEvent(new Event('input'))"></textarea>
            </div>
            <div x-show="ask" x-cloak class="fixed inset-0 z-[60] flex items-start justify-center p-4 pt-[18vh]" style="background:var(--scrim)">
                <div role="alertdialog" aria-modal="true" class="{{ $modalC }} max-w-[440px]" style="{{ $mstyle }}" x-trap="ask">
                    <h3 class="text-lg font-bold">{{ __('Kaydedilmemiş değişiklikler var') }}</h3>
                    <p class="mt-2 text-sm np-muted">{{ __('Kapatırsan yaptığın değişiklikler kaybolur.') }}</p>
                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" class="np-btn" x-on:click="ask = false">{{ __('Düzenlemeye dön') }}</button>
                        <button type="button" class="np-btn np-btn-primary" x-on:click="ask = false; $wire.closeEditor()">{{ __('Kaydetmeden kapat') }}</button>
                    </div>
                </div>
            </div>
            @if ($modal === 'conflict')
                <div class="fixed inset-0 z-[60] flex items-start justify-center p-4 pt-[18vh]" style="background:var(--scrim)">
                    <div role="alertdialog" aria-modal="true" class="{{ $modalC }} max-w-[460px]" style="{{ $mstyle }}" x-trap="true">
                        <h3 class="text-lg font-bold">{{ __('Dosya başka bir yerden değişti') }}</h3>
                        <p class="mt-2 text-sm np-muted">{{ __('Sen düzenlerken dosya değiştirildi (ör. SFTP ya da sitenin kendisi). Üzerine yazarsan o değişiklik kaybolur.') }}</p>
                        <div class="mt-6 flex justify-end gap-2">
                            <button type="button" class="np-btn" wire:click="closeModal">{{ __('Vazgeç') }}</button>
                            <button type="button" class="np-btn np-btn-primary" wire:click="save(true)">{{ __('Yine de kaydet') }}</button>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    @endif
</div>

