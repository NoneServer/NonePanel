@php $lv = ['critical' => ['var(--accent-text)', 'var(--accent-soft)', 'alert'], 'warning' => ['var(--warning)', 'var(--warning-soft)', 'alert'], 'info' => ['var(--info)', 'var(--info-soft)', 'refresh']]; @endphp
<div class="relative" wire:poll.30s x-data="{ open: false }" x-on:keydown.escape.window="open = false" x-on:click.outside="open = false">
    <button type="button" x-on:click="open = !open" class="relative grid {{ $mobile ? 'h-11 w-11' : 'h-[46px] w-[46px]' }} place-items-center rounded-[14px] border" style="background:var(--surface);border-color:var(--border)"
        aria-label="{{ __('Bildirimler') }}{{ $unread ? ': '.__(':n okunmamış', ['n' => $unread]) : '' }}" x-bind:aria-expanded="open">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.9 1.9 0 0 0 3.4 0"/></svg>
        @if ($unread)<span class="absolute -right-1 -top-1 grid h-5 min-w-5 place-items-center rounded-full px-1 text-[11px] font-bold" style="background:var(--signal);color:#fff">{{ $unread > 99 ? '99+' : $unread }}</span>@endif
    </button>
    <div x-show="open" x-cloak x-transition.origin.top.right class="absolute right-0 z-50 mt-2 w-[min(380px,calc(100vw-2rem))] overflow-hidden rounded-2xl border" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-float)">
        <div class="flex items-center justify-between border-b px-4 py-3" style="border-color:var(--border)">
            <span class="font-bold">{{ __('Bildirimler') }}</span>
            @if ($unread)<button type="button" wire:click="readAll" class="text-[13px] font-semibold" style="color:var(--accent-text)">{{ __('Tümünü okundu say') }}</button>@endif
        </div>
        <div class="np-scroll max-h-[60vh] overflow-y-auto">
            @forelse ($latest as $n)
                @php [$c, $bg, $ic] = $lv[$n->data['level'] ?? 'info'] ?? $lv['info']; @endphp
                <button type="button" wire:click="open('{{ $n->id }}')" class="flex w-full items-start gap-3 border-b px-4 py-3 text-left" style="border-color:var(--border);{{ $n->read_at ? '' : 'background:var(--surface-2)' }}">
                    <span class="mt-0.5 grid h-8 w-8 flex-none place-items-center rounded-lg" style="background:{{ $bg }};color:{{ $c }}"><x-icon :name="$ic" :size="16" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-[13px] {{ $n->read_at ? 'font-medium' : 'font-bold' }}">{{ \App\Services\Alerts::show($n->data, 'title') }}</span>
                        <span class="mt-0.5 block text-[12px] np-muted">{{ \Illuminate\Support\Str::limit(\App\Services\Alerts::show($n->data, 'body'), 110) }}</span>
                        <span class="mt-1 block text-[11px] np-muted">{{ $n->created_at->diffForHumans() }}</span>
                    </span>
                    @unless ($n->read_at)<span class="mt-1.5 h-2 w-2 flex-none rounded-full" style="background:var(--signal)" aria-label="{{ __('okunmamış') }}"></span>@endunless
                </button>
            @empty
                <p class="px-4 py-8 text-center text-sm np-muted">{{ __('Bildirim yok. Her şey yolunda.') }}</p>
            @endforelse
        </div>
        <a href="{{ route('notifications') }}" wire:navigate class="block px-4 py-3 text-center text-[13px] font-semibold" style="color:var(--accent-text)">{{ __('Tüm bildirimler') }}</a>
    </div>
</div>
