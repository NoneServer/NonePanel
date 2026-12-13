{{-- Asistan mesajları (#114): tam sayfa ve yan panel ortak. Gerekli: $msgs, $pending, $tools, $working, $error, $stateBadge --}}
@php
    use App\Ai\Tools; use App\Livewire\Ai\Index as Ai;
    $stateBadge ??= fn ($s) => match ($s) {
        'done' => [__('Onaylandı, yapıldı'), 'var(--success-soft)', 'var(--success)'],
        'rejected' => [__('Reddedildi'), 'var(--surface-2)', 'inherit'],
        'failed' => [__('Onaylandı, başarısız'), 'var(--accent-soft)', 'var(--accent-text)'],
        default => [__('Onay bekliyor'), 'var(--warning-soft)', 'var(--warning)'],
    };
@endphp
@foreach ($msgs as $i => $m)
    @if ($m['role'] === 'user')
        <div wire:key="m{{ $i }}" class="ml-auto max-w-[85%] whitespace-pre-wrap break-words rounded-2xl rounded-br-md px-4 py-2.5 text-[14px]" style="background:var(--accent);color:var(--on-accent)">{{ $m['text'] }}</div>
    @elseif ($m['role'] === 'assistant')
        <div wire:key="m{{ $i }}" class="flex max-w-[92%] flex-col gap-2">
            @if (($m['text'] ?? '') !== '')
                <div class="np-md break-words text-[14px] leading-6">{!! Ai::markdown($m['text']) !!}</div>
            @endif
            @php $reads = collect($m['calls'] ?? [])->reject(fn ($c) => ($tools[$c['name']]['write'] ?? false)); @endphp
            @if ($reads->isNotEmpty())
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($reads as $c)
                        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[12px] np-muted" style="background:var(--surface-2)"><x-icon name="search" :size="12" />{{ Tools::label($c['name']) }}@if ($d = Tools::detail($c['args'] ?? [])) <span class="font-mono">· {{ $d }}</span>@endif</span>
                    @endforeach
                </div>
            @endif
        </div>
    @elseif ($m['role'] === 'tool' && ! empty($m['decisions']))
        <div wire:key="m{{ $i }}" class="flex max-w-[92%] flex-col gap-2">
            @foreach ($m['decisions'] as $d)
                @php [$bl, $bb, $bf] = $stateBadge($d['state']); @endphp
                <div class="flex flex-wrap items-center gap-2 rounded-2xl border px-4 py-2.5 text-[13px]" style="border-color:var(--border)">
                    <x-icon name="shield" :size="14" /><span class="min-w-0 flex-1">{{ $d['summary'] }}</span>
                    <span class="np-badge" style="background:{{ $bb }};color:{{ $bf }}">{{ $bl }}</span>
                    @if (! empty($d['error']))<span class="w-full text-[12px]" style="color:var(--accent-text)">{{ is_string($d['error']) ? $d['error'] : '' }}</span>@endif
                </div>
            @endforeach
        </div>
    @endif
@endforeach

@if ($pending)
    <div class="flex max-w-[92%] flex-col gap-2" wire:key="pending">
        @foreach ($pending['calls'] as $p)
            <div wire:key="p-{{ $p['id'] }}" class="flex flex-col gap-3 rounded-2xl border p-4" style="border-color:var(--warning);background:var(--warning-soft)">
                <div class="flex items-start gap-2.5">
                    <span style="color:var(--warning)"><x-icon name="shield" :size="18" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[12px] font-semibold np-muted">{{ __('Asistan şu değişikliği yapmak istiyor') }}</div>
                        <div class="mt-0.5 text-[14px] font-semibold">{{ $p['summary'] }}</div>
                    </div>
                </div>
                @if ($p['state'] === 'wait')
                    <div class="flex justify-end gap-2">
                        <button type="button" wire:click="decide('{{ $p['id'] }}', false)" class="np-btn !py-1.5 text-[13px]">{{ __('Reddet') }}</button>
                        <button type="button" wire:click="decide('{{ $p['id'] }}', true)" class="np-btn np-btn-primary !py-1.5 text-[13px]">{{ __('Onayla ve yap') }}</button>
                    </div>
                @else
                    @php [$bl, $bb, $bf] = $stateBadge($p['state']); @endphp
                    <span class="np-badge self-end" style="background:{{ $bb }};color:{{ $bf }}">{{ $bl }}</span>
                @endif
            </div>
        @endforeach
    </div>
@endif

@if ($working)
    <div class="flex items-center gap-2 text-[13px] np-muted" role="status"><span class="np-dots" aria-hidden="true"><i></i><i></i><i></i></span>{{ __('Bakıyor…') }}
        <button type="button" wire:click="stop" class="ml-2 underline">{{ __('Durdur') }}</button></div>
@endif
@if ($error)
    <div class="flex items-start gap-2 rounded-2xl border px-4 py-3 text-[13px]" role="alert" style="border-color:var(--accent);color:var(--accent-text)"><x-icon name="alert" :size="16" /><span>{{ $error }}</span></div>
@endif
