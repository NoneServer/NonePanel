{{-- Destek yazışması (#116). $messages: müşteride yalnızca publicMessages (iç notlar sorguya hiç girmez) --}}
@php $fileRoute = $admin ? 'support.file' : 'u.support.file'; @endphp
<div class="flex flex-col gap-3">
    @foreach ($messages as $m)
        @if ($m->author_type === 'system')
            <div wire:key="sm-{{ $m->id }}" class="flex items-center gap-2 py-1 text-[12px] np-muted"><span class="h-px flex-1" style="background:var(--border)"></span>{{ $m->body }} · {{ $m->created_at->translatedFormat('j M H:i') }}<span class="h-px flex-1" style="background:var(--border)"></span></div>
        @else
            @php $mine = $admin ? $m->author_type === 'admin' : $m->author_type === 'customer'; @endphp
            <article wire:key="sm-{{ $m->id }}" class="flex max-w-[88%] flex-col gap-2 rounded-2xl border px-4 py-3 {{ $mine ? 'ml-auto' : '' }}"
                style="border-color:{{ $m->internal ? 'var(--warning)' : 'var(--border)' }};background:{{ $m->internal ? 'var(--warning-soft)' : ($mine ? 'var(--surface-2)' : 'var(--surface)') }}">
                <header class="flex flex-wrap items-center gap-2 text-[12px] np-muted">
                    <span class="font-semibold" style="color:var(--text)">{{ $m->author_name }}</span>
                    <span>{{ $m->author_type === 'admin' ? __('Destek ekibi') : __('Müşteri') }}</span>
                    @if ($m->internal)<span class="np-badge np-badge-warn">{{ __('İç not — müşteri görmez') }}</span>@endif
                    <span class="ml-auto" title="{{ $m->created_at->translatedFormat('j F Y H:i') }}">{{ $m->created_at->diffForHumans() }}</span>
                </header>
                <div class="whitespace-pre-wrap break-words text-[14px] leading-6">{{ $m->body }}</div>
                @if (! empty($m->attachments))
                    <div class="flex flex-wrap gap-2">
                        @foreach ($m->attachments as $f)
                            <a href="{{ route($fileRoute, ['message' => $m->id, 'file' => $f['file']]) }}" target="_blank" rel="noopener" class="inline-flex max-w-full items-center gap-1.5 rounded-xl border px-2.5 py-1.5 text-[12px]" style="border-color:var(--border);background:var(--surface)">
                                <x-icon name="{{ str_starts_with($f['mime'], 'image/') ? 'eye' : 'copy' }}" :size="13" /><span class="truncate">{{ $f['name'] }}</span><span class="np-muted">{{ \Illuminate\Support\Number::fileSize($f['size']) }}</span></a>
                        @endforeach
                    </div>
                @endif
            </article>
        @endif
    @endforeach
</div>
