<div class="flex flex-col gap-1.5">
    <label for="mm-p" class="text-[13px] font-semibold">{{ __('Parola') }}</label>
    <div class="flex gap-2">
        <input id="mm-p" wire:model="mPassword" class="np-input min-w-0 flex-1 font-mono" autocomplete="new-password" spellcheck="false" required>
        <button type="button" wire:click="newPassword" class="np-btn !px-3" aria-label="{{ __('Yeni parola üret') }}" title="{{ __('Yeni parola üret') }}"><x-icon name="refresh" :size="16" /></button>
    </div>
    <p class="text-[12px] np-muted">{{ __('Güçlü bir parola önerildi; istersen değiştir. Kaydedince bir kez gösterilir.') }}</p>
</div>
