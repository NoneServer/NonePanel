<fieldset class="mt-4 grid gap-2 sm:grid-cols-2">
    <legend class="mb-2 text-[13px] font-semibold">{{ __('Tür') }}</legend>
    @foreach (['shared' => [__('Paylaşımlı'), __('Birçok hesap bu IP\'yi kullanabilir.')], 'dedicated' => [__('Özel'), __('Tek hesap; site yalnızca bu IP\'de, giden bağlantılar bu IP\'den.')]] as $k => [$t, $h])
        <label class="flex cursor-pointer items-start gap-3 rounded-xl border px-3.5 py-3" style="border-color:{{ $type === $k ? 'var(--accent)' : 'var(--border)' }}">
            <input type="radio" wire:model.live="type" value="{{ $k }}" class="mt-1" @checked($type === $k)>
            <span class="text-sm"><span class="font-semibold">{{ __($t) }}</span><span class="block text-[13px] np-muted">{{ __($h) }}</span></span>
        </label>
    @endforeach
</fieldset>
