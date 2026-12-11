<fieldset class="flex flex-col gap-2"><legend class="mb-1 text-[13px] font-semibold">{{ __('Klasör') }}</legend>
    <label class="flex cursor-pointer items-center gap-3"><input type="radio" wire:model.live="mDocMode" value="auto"><span class="text-sm">{{ __('Otomatik (<alan adı>/public_html)') }}</span></label>
    <label class="flex cursor-pointer items-center gap-3"><input type="radio" wire:model.live="mDocMode" value="custom"><span class="text-sm">{{ __('Kendi seçtiğim klasör') }}</span></label>
    @if ($mDocMode === 'custom')
        <input wire:model="mDocRoot" class="np-input font-mono" placeholder="public_html/blog" spellcheck="false">
        <p class="text-[12px] np-muted">{{ __('Ana klasörüne göre yol; klasör yoksa oluşturulur.') }}</p>
        @error('mDocRoot')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
    @endif
</fieldset>
