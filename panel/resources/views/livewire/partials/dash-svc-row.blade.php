{{-- Genel bakış Servisler kartı satırı (dashboard.blade.php) --}}
@php
    [$pc, $pt] = $pill($s['state']); $active = $s['state'] === 'active';
    $isProb = $s['state'] !== 'active' && ($s['state'] === 'failed' || $s['enabled'] === 'enabled');
@endphp
<div class="flex min-w-0 items-center gap-2.5 rounded-xl px-3 py-2.5" style="background:{{ $isProb ? 'var(--surface)' : 'var(--surface-2)' }}" wire:key="svc-{{ $s['unit'] }}-{{ $loop->index }}-{{ $tab['id'] ?? 'p' }}">
                        <span class="h-2.5 w-2.5 flex-none rounded-full" style="background:{{ $active ? 'var(--success)' : ($isProb ? 'var(--accent)' : 'var(--text-muted)') }}"></span>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-semibold">{{ __($s['title']) }}</div>
                            <div class="truncate font-mono text-xs np-muted" @if ($active) title="{{ __('Çalışma süresi') }}: {{ $D::duration($s['since_sec']) }}" @endif>{{ $s['unit'] }}@if ($active) · {{ $s['memory_mb'] }} MB @endif</div>
                        </div>
                        <span class="np-badge {{ $pc }} whitespace-nowrap">{{ $pt }}</span>
                        <button type="button" wire:click="ask('{{ $s['unit'] }}', 'restart')" aria-label="{{ __(':s yeniden başlat', ['s' => __($s['title'])]) }}" title="{{ __('Yeniden başlat') }}" class="grid h-9 w-9 flex-none place-items-center rounded-[10px] border transition active:scale-95" style="border-color:var(--border);background:var(--surface)"><x-icon name="refresh" :size="16" wire:loading.class="animate-spin" wire:target="confirmPending" /></button>
                        @if ($s['kind'] === 'locked')
                            <span class="grid h-9 w-9 flex-none place-items-center np-muted" title="{{ __('Panel bu servis üzerinden çalışır, yalnızca yeniden başlatılabilir') }}"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-label="{{ __('Kilitli') }}"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></span>
                        @elseif ($active)
                            <button type="button" wire:click="ask('{{ $s['unit'] }}', 'stop')" aria-label="{{ __(':s durdur', ['s' => __($s['title'])]) }}" title="{{ __('Durdur') }}" class="grid h-9 w-9 flex-none place-items-center rounded-[10px] border transition active:scale-95" style="border-color:var(--border);background:var(--surface);color:var(--accent-text)"><svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="5" y="5" width="14" height="14" rx="3"/></svg></button>
                        @else
                            <button type="button" wire:click="startService('{{ $s['unit'] }}')" aria-label="{{ __(':s başlat', ['s' => __($s['title'])]) }}" title="{{ __('Başlat') }}" class="grid h-9 w-9 flex-none place-items-center rounded-[10px] transition active:scale-95" style="background:var(--success);color:#fff"><svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 4.5v15a1 1 0 0 0 1.5.9l12-7.5a1 1 0 0 0 0-1.8l-12-7.5A1 1 0 0 0 7 4.5z"/></svg></button>
                        @endif
                    </div>
