{{-- Kullanım kılavuzu (#118) --}}
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Yardım ve kullanım kılavuzu') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ $panel === 'root'
                ? __('Panelin her bölümünün ne işe yaradığı ve adım adım nasıl kullanıldığı. Her sayfanın üstündeki ? düğmesi doğrudan o sayfanın konusunu açar.')
                : __('Panelinin her bölümünün ne işe yaradığı ve adım adım nasıl kullanıldığı. Her sayfanın üstündeki ? düğmesi doğrudan o sayfanın konusunu açar.') }}</p>
        </div>
        <input type="search" wire:model.live.debounce.300ms="q" class="np-input sm:!w-[320px]" placeholder="{{ __('Kılavuzda ara…') }}" aria-label="{{ __('Kılavuzda ara') }}">
    </section>

    <div class="grid gap-6 lg:grid-cols-[260px_minmax(0,1fr)]">
        <nav data-np-doc-nav class="np-card hover:transform-none relative flex max-h-[calc(100vh-200px)] flex-col gap-4 self-start overflow-y-auto !p-4 lg:sticky lg:top-6" aria-label="{{ __('Kılavuz konuları') }}">
            @foreach ($sections as $sec => $list)
                <div>
                    <div class="mb-1 px-2 text-[11px] font-bold uppercase tracking-wider np-muted">{{ $sec }}</div>
                    @foreach ($list as $d)
                        <a href="{{ route($route, ['slug' => $d['slug']]) }}" wire:navigate class="block rounded-xl px-2.5 py-1.5 text-[13px] {{ $doc && $doc['slug'] === $d['slug'] ? 'font-semibold' : 'np-muted' }}" @if ($doc && $doc['slug'] === $d['slug']) style="background:var(--surface-2);color:var(--text)" aria-current="page" @endif>{{ $d['title'] }}</a>
                    @endforeach
                </div>
            @endforeach
        </nav>

        <div class="min-w-0">
            @if ($hits !== null)
                <section class="np-card hover:transform-none flex flex-col gap-1 !p-5">
                    <h2 class="mb-2 text-[15px] font-bold">{{ __(':n sonuç', ['n' => count($hits)]) }}</h2>
                    @forelse ($hits as $h)
                        <a href="{{ route($route, ['slug' => $h['slug']]) }}" wire:navigate class="block rounded-xl px-3 py-2.5 hover:bg-[var(--surface-2)]">
                            <div class="text-[14px] font-semibold">{{ $h['title'] }} <span class="text-[12px] font-normal np-muted">· {{ $h['section'] }}</span></div>
                            <div class="mt-0.5 text-[13px] np-muted">{{ $h['snippet'] }}</div>
                        </a>
                    @empty
                        <p class="text-[14px] np-muted">{{ __('Sonuç yok. Başka bir kelimeyle dene ya da asistana sor.') }}</p>
                    @endforelse
                </section>
            @elseif ($doc)
                <article class="np-card hover:transform-none !p-7 sm:!p-9">
                    <div class="mb-1 text-[12px] font-semibold uppercase tracking-wider np-muted">{{ $doc['section'] }}</div>
                    <h1 class="text-[28px] font-bold tracking-[-0.5px]">{{ $doc['title'] }}</h1>
                    @if ($doc['summary'])<p class="mt-2 text-[15px] np-muted">{{ $doc['summary'] }}</p>@endif
                    @php $target = collect($doc['routes'])->first(fn ($r) => \Illuminate\Support\Facades\Route::has($r)); @endphp
                    <div class="mt-4 flex flex-wrap gap-2">
                        @if ($target)<a href="{{ route($target) }}" wire:navigate class="np-btn np-btn-primary inline-flex !h-9 items-center !px-3 text-[13px]">{{ __('Bu sayfaya git') }}</a>@endif
                        @if ($doc['lang'] !== \App\Support\Docs::lang())<span class="np-badge np-badge-off">{{ __('Bu konunun çevirisi henüz yok; Türkçesi gösteriliyor.') }}</span>@endif
                    </div>
                    @if (count($toc) > 2)
                        <nav class="mt-6 rounded-2xl p-4 text-[13px]" style="background:var(--surface-2)" aria-label="{{ __('İçindekiler') }}">
                            <div class="mb-1.5 font-semibold">{{ __('İçindekiler') }}</div>
                            @foreach ($toc as $t)<a href="#{{ $t['id'] }}" class="block py-0.5 np-muted {{ $t['level'] === 3 ? 'pl-4' : '' }}">{{ $t['text'] }}</a>@endforeach
                        </nav>
                    @endif
                    <div class="np-md np-doc mt-6 text-[15px] leading-7">{!! $html !!}</div>
                    <div class="mt-10 flex flex-wrap justify-between gap-3 border-t pt-5" style="border-color:var(--border)">
                        @if ($prev)<a href="{{ route($route, ['slug' => $prev['slug']]) }}" wire:navigate class="np-btn inline-flex items-center">← {{ $prev['title'] }}</a>@else<span></span>@endif
                        @if ($next)<a href="{{ route($route, ['slug' => $next['slug']]) }}" wire:navigate class="np-btn inline-flex items-center">{{ $next['title'] }} →</a>@endif
                    </div>
                </article>
            @else
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($sections as $sec => $list)
                        <section class="np-card np-rise flex flex-col gap-2 !p-5">
                            <h2 class="text-[16px] font-bold">{{ $sec }}</h2>
                            @foreach ($list as $d)
                                <a href="{{ route($route, ['slug' => $d['slug']]) }}" wire:navigate class="block rounded-xl px-2 py-1.5 hover:bg-[var(--surface-2)]">
                                    <div class="text-[14px] font-semibold">{{ $d['title'] }}</div>
                                    @if ($d['summary'])<div class="text-[12px] np-muted">{{ $d['summary'] }}</div>@endif
                                </a>
                            @endforeach
                        </section>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
