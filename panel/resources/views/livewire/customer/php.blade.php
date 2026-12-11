<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('PHP') }}</h1>
        <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('Sitenin hangi PHP sürümüyle çalışacağını seç. Değişiklik tüm alan adlarında birlikte uygulanır; önce sitenin (ör. WordPress ve eklentilerinin) yeni sürümü desteklediğinden emin ol.') }}</p>
    </section>
    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif
    <form wire:submit="save" class="np-card np-rise flex max-w-[640px] flex-col gap-4 !p-6">
        <div class="text-sm">{{ __('Şu anki sürüm') }}: <span class="font-mono text-base font-bold">PHP {{ $current }}</span></div>
        @if ($canChange)
            <fieldset class="flex flex-col gap-2"><legend class="mb-2 text-[13px] font-semibold">{{ __('Sürüm') }}</legend>
                <div class="grid gap-2 sm:grid-cols-3">
                    @foreach ($allowedVersions as $v)
                        <label wire:key="v-{{ $v }}" class="cursor-pointer rounded-xl border-2 px-4 py-3 text-center font-mono font-bold" style="border-color:{{ $selected === $v ? 'var(--accent)' : 'var(--border)' }};background:{{ $selected === $v ? 'var(--accent-soft)' : 'var(--surface-2)' }}">
                            <input type="radio" wire:model.live="selected" value="{{ $v }}" class="sr-only">PHP {{ $v }}@if ($v === $current)<span class="block text-[11px] font-normal np-muted">{{ __('şu an') }}</span>@endif
                        </label>
                    @endforeach
                </div>
            </fieldset>
            @error('selected')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
            <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" @disabled($selected === $current)>{{ __('Uygula') }}</button></div>
        @else
            <p class="text-sm np-muted">{{ __('Paketinde PHP sürümünü değiştirme izni yok. Farklı bir sürüm gerekirse hizmet sağlayıcınla görüş.') }}</p>
        @endif
    </form>
</div>
