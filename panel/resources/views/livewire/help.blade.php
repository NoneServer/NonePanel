{{-- Kullanım kılavuzu (#118, yeniden tasarım #141): sol konu ağacı, içerik, sağda "bu sayfada" --}}
@php
    $iconFor = function (string $sec) {
        $s = mb_strtolower($sec);
        foreach (['başla' => 'sparkle', 'start' => 'sparkle', 'hesap' => 'users', 'account' => 'users', 'alan' => 'globe', 'domain' => 'globe', 'site' => 'globe', 'dns' => 'dns',
            'e-posta' => 'mail', 'mail' => 'mail', 'veritaban' => 'db', 'database' => 'db', 'php' => 'code', 'uygulama' => 'code', 'app' => 'code', 'dosya' => 'folder', 'file' => 'folder',
            'yedek' => 'box', 'backup' => 'box', 'güvenlik' => 'shield', 'security' => 'shield', 'sunucu' => 'server', 'server' => 'server', 'araç' => 'cog', 'tool' => 'cog',
            'izleme' => 'eye', 'monitor' => 'eye', 'destek' => 'mail', 'support' => 'mail'] as $k => $i) {
            if (str_contains($s, $k)) {
                return $i;
            }
        }

        return 'info';
    };
@endphp
<div class="np-docs" x-data="npDocs" x-on:np-doc-search.window="focus()" x-on:keydown.window="key($event)">
    @php $npToc = $doc && $hits === null && count($toc) > 1; @endphp
    <div class="grid gap-8 lg:grid-cols-[270px_minmax(0,1fr)] {{ $npToc ? 'xl:grid-cols-[270px_minmax(0,1fr)_220px]' : '' }}">
        {{-- sol: konular --}}
        <aside class="np-docs-side lg:sticky lg:top-[88px] lg:max-h-[calc(100vh-110px)] lg:overflow-y-auto np-scroll" aria-label="{{ __('Kılavuz konuları') }}">
            <label class="np-docs-search mb-4 flex h-11 items-center gap-2 rounded-xl border px-3 np-muted">
                <x-icon name="search" :size="16" />
                <input x-ref="q" type="search" wire:model.live.debounce.250ms="q" placeholder="{{ __('Kılavuzda ara…') }}" aria-label="{{ __('Kılavuzda ara') }}" class="min-w-0 flex-1 bg-transparent text-[14px] outline-none" style="color:var(--text)">
                <kbd class="np-kbd">/</kbd>
            </label>
            <a href="{{ route($route) }}" wire:navigate class="np-docs-link mb-3 {{ ! $doc && $hits === null ? 'is-active' : '' }}"><x-icon name="home" :size="16" />{{ __('Kılavuz ana sayfası') }}</a>
            @foreach ($sections as $sec => $list)
                @php $open = $doc ? collect($list)->contains('slug', $doc['slug']) : false; @endphp
                <div x-data="{ o: @js($open || ! $doc) }" class="mb-1">
                    <button type="button" x-on:click="o = !o" class="np-docs-group" x-bind:aria-expanded="o">
                        <span class="np-docs-gic"><x-icon :name="$iconFor($sec)" :size="14" /></span>
                        <span class="flex-1 text-left">{{ $sec }}</span>
                        <span class="text-[11px] font-normal np-muted">{{ count($list) }}</span>
                        <x-icon name="chevron" :size="14" class="transition-transform" x-bind:class="o && 'rotate-90'" />
                    </button>
                    <div x-show="o" x-collapse class="ml-[18px] border-l pl-2" style="border-color:var(--border)">
                        @foreach ($list as $d)
                            <a href="{{ route($route, ['slug' => $d['slug']]) }}" wire:navigate class="np-docs-item {{ $doc && $doc['slug'] === $d['slug'] ? 'is-active' : '' }}" @if ($doc && $doc['slug'] === $d['slug']) aria-current="page" @endif>{{ $d['title'] }}</a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </aside>

        {{-- orta --}}
        <div class="min-w-0">
            @if ($hits !== null)
                <section class="np-rise">
                    <h1 class="text-[26px] font-bold tracking-[-0.4px]">{{ __('“:q” için sonuçlar', ['q' => $q]) }}</h1>
                    <p class="mt-1 text-[14px] np-muted">{{ __(':n sonuç', ['n' => count($hits)]) }}</p>
                    <div class="mt-5 flex flex-col gap-2.5">
                        @forelse ($hits as $h)
                            <a href="{{ route($route, ['slug' => $h['slug']]) }}" wire:navigate class="np-docs-hit">
                                <div class="flex flex-wrap items-center gap-2"><span class="text-[15px] font-semibold">{{ $h['title'] }}</span><span class="np-docs-chip">{{ $h['section'] }}</span></div>
                                <div class="mt-1 text-[13px] leading-relaxed np-muted">{!! preg_replace('/('.preg_quote(e($q), '/').')/iu', '<mark>$1</mark>', e($h['snippet'])) !!}</div>
                            </a>
                        @empty
                            <div class="np-docs-empty"><x-icon name="search" :size="28" /><p>{{ __('Sonuç yok. Başka bir kelimeyle dene ya da asistana sor.') }}</p></div>
                        @endforelse
                    </div>
                </section>
            @elseif ($doc)
                <article class="np-rise">
                    <nav class="flex flex-wrap items-center gap-1.5 text-[13px] np-muted" aria-label="{{ __('Konum') }}">
                        <a href="{{ route($route) }}" wire:navigate class="hover:underline">{{ __('Kılavuz') }}</a><x-icon name="chevron" :size="13" /><span>{{ $doc['section'] }}</span>
                    </nav>
                    <h1 class="mt-3 text-[34px] font-extrabold leading-tight tracking-[-0.8px]">{{ $doc['title'] }}</h1>
                    @if ($doc['summary'])<p class="mt-3 max-w-[760px] text-[17px] leading-relaxed np-muted">{{ $doc['summary'] }}</p>@endif
                    @php $target = collect($doc['routes'])->first(fn ($r) => \Illuminate\Support\Facades\Route::has($r)); @endphp
                    <div class="mt-5 flex flex-wrap items-center gap-2.5">
                        @if ($target)<a href="{{ route($target) }}" wire:navigate class="np-btn np-btn-primary inline-flex !h-10 items-center gap-2 !px-4 text-[13px]"><x-icon name="external" :size="15" />{{ __('Bu sayfaya git') }}</a>@endif
                        <span class="np-docs-chip"><x-icon name="clock" :size="13" />{{ __(':n dk okuma', ['n' => $minutes]) }}</span>
                        @if ($doc['lang'] !== \App\Support\Docs::lang())<span class="np-badge np-badge-off">{{ __('Bu konunun çevirisi henüz yok; Türkçesi gösteriliyor.') }}</span>@endif
                    </div>
                    @if (count($toc) > 2)
                        <details class="np-docs-toc-m mt-6 xl:hidden"><summary>{{ __('Bu sayfada') }}</summary>
                            @foreach ($toc as $t)<a href="#{{ $t['id'] }}" class="block py-1 np-muted {{ $t['level'] === 3 ? 'pl-4' : '' }}">{{ $t['text'] }}</a>@endforeach
                        </details>
                    @endif
                    <div class="np-md np-doc np-docs-body-text mt-8">{!! $html !!}</div>
                    <div class="mt-12 grid gap-3 sm:grid-cols-2">
                        @if ($prev)<a href="{{ route($route, ['slug' => $prev['slug']]) }}" wire:navigate class="np-docs-nav"><span class="text-[12px] np-muted">← {{ __('Önceki') }}</span><span class="font-semibold">{{ $prev['title'] }}</span></a>@else<span></span>@endif
                        @if ($next)<a href="{{ route($route, ['slug' => $next['slug']]) }}" wire:navigate class="np-docs-nav text-right"><span class="text-[12px] np-muted">{{ __('Sonraki') }} →</span><span class="font-semibold">{{ $next['title'] }}</span></a>@endif
                    </div>
                </article>
            @else
                <section class="np-docs-hero np-rise">
                    <div class="relative z-10 max-w-[760px]">
                        <span class="np-docs-chip"><x-icon name="sparkle" :size="13" />{{ __(':n konu', ['n' => $total]) }}</span>
                        <h1 class="mt-4 text-[38px] font-extrabold leading-[1.1] tracking-[-1px]">{{ $panel === 'root' ? __('NonePanel kullanım kılavuzu') : __('Panel kullanım kılavuzu') }}</h1>
                        <p class="mt-3 text-[16px] leading-relaxed np-muted">{{ $panel === 'root'
                            ? __('Panelin her bölümünün ne işe yaradığı ve adım adım nasıl kullanıldığı. Panelde her sayfanın üstündeki ? düğmesi doğrudan o sayfanın konusunu açar.')
                            : __('Panelinin her bölümünün ne işe yaradığı ve adım adım nasıl kullanıldığı. Panelde her sayfanın üstündeki ? düğmesi doğrudan o sayfanın konusunu açar.') }}</p>
                        <button type="button" x-on:click="focus()" class="np-docs-bigsearch mt-6"><x-icon name="search" :size="18" /><span>{{ __('Ne yapmak istiyorsun? Örn. SSL, yedek, e-posta…') }}</span><kbd class="np-kbd">/</kbd></button>
                    </div>
                </section>
                <div class="mt-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($sections as $sec => $list)
                        <section class="np-docs-card np-rise">
                            <div class="flex items-center gap-3"><span class="np-docs-cic"><x-icon :name="$iconFor($sec)" :size="18" /></span>
                                <div><h2 class="text-[16px] font-bold">{{ $sec }}</h2><div class="text-[12px] np-muted">{{ __(':n konu', ['n' => count($list)]) }}</div></div></div>
                            <div class="mt-3 flex flex-col">
                                @foreach (array_slice($list, 0, 6) as $d)
                                    <a href="{{ route($route, ['slug' => $d['slug']]) }}" wire:navigate class="np-docs-li">
                                        <span class="font-medium">{{ $d['title'] }}</span>
                                        @if ($d['summary'])<span class="block text-[12px] leading-snug np-muted">{{ \Illuminate\Support\Str::limit($d['summary'], 90) }}</span>@endif
                                    </a>
                                @endforeach
                                @if (count($list) > 6)<span class="mt-1 px-2 text-[12px] np-muted">{{ __('ve :n konu daha — soldaki listeden', ['n' => count($list) - 6]) }}</span>@endif
                            </div>
                        </section>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- sağ: bu sayfada --}}
        @if ($npToc)
            <aside class="hidden xl:block">
                <nav class="np-docs-toc sticky top-[88px]" x-data="npTocSpy" aria-label="{{ __('Bu sayfada') }}">
                    <div class="mb-2 text-[11px] font-bold uppercase tracking-wider np-muted">{{ __('Bu sayfada') }}</div>
                    @foreach ($toc as $t)<a href="#{{ $t['id'] }}" data-id="{{ $t['id'] }}" class="{{ $t['level'] === 3 ? 'pl-3' : '' }}" x-bind:class="active === @js($t['id']) && 'is-active'">{{ $t['text'] }}</a>@endforeach
                </nav>
            </aside>
        @endif
    </div>
</div>
