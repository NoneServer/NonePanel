{{-- Ek seçici (#116): $prop = Livewire özelliği (files | replyFiles), $list = seçilen dosyalar --}}
<div class="flex flex-col gap-2">
    <div class="flex flex-wrap items-center gap-2">
        <label class="np-btn inline-flex !h-9 cursor-pointer items-center gap-2 !px-3 text-[13px]">
            <x-icon name="plus" :size="14" />{{ __('Dosya ekle') }}
            <input type="file" class="sr-only" multiple wire:model="{{ $prop }}" accept=".png,.jpg,.jpeg,.webp,.pdf,.txt,.log">
        </label>
        <span class="text-[12px] np-muted">{{ __('En fazla :n dosya, her biri :k MB: ekran görüntüsü (PNG, JPG, WebP), PDF, TXT, LOG.', ['n' => \App\Services\Support::MAX_FILES, 'k' => \App\Services\Support::MAX_KB / 1024]) }}</span>
        <span wire:loading wire:target="{{ $prop }}" class="text-[12px] np-muted">{{ __('Yükleniyor…') }}</span>
    </div>
    @if (count($list))
        <div class="flex flex-wrap gap-2">
            @foreach ($list as $i => $f)
                <span wire:key="{{ $prop }}-{{ $i }}" class="inline-flex items-center gap-1.5 rounded-xl px-2.5 py-1 text-[12px]" style="background:var(--surface-2)">
                    <span class="max-w-[220px] truncate">{{ method_exists($f, 'getClientOriginalName') ? $f->getClientOriginalName() : '' }}</span>
                    <button type="button" wire:click="removeFile('{{ $prop }}', {{ $i }})" aria-label="{{ __('Kaldır') }}"><x-icon name="x" :size="12" /></button>
                </span>
            @endforeach
        </div>
    @endif
</div>
