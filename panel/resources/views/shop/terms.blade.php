<x-layouts.shop :title="$title">
    <h1 class="text-[28px] font-bold tracking-[-0.5px]">{{ $title }}</h1>
    @if ($text === '')
        <p class="mt-4 text-[14px] np-muted">{{ __('Bu metin henüz eklenmedi.') }}</p>
    @else
        <div class="np-card mt-6 whitespace-pre-line !p-6 text-[14px] leading-relaxed">{{ $text }}</div>
    @endif
</x-layouts.shop>
