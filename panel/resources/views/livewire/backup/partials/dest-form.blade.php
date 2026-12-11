<div class="grid gap-4 sm:grid-cols-2">
    <div class="flex flex-col gap-1.5"><label for="df-name" class="text-[12px] font-semibold np-muted">{{ __('Ad') }}</label>
        <input id="df-name" wire:model="f.name" class="np-input" maxlength="60"></div>
    @if ($withFolder)
        <div class="flex flex-col gap-1.5"><label for="df-folder" class="text-[12px] font-semibold np-muted">{{ __('Buluttaki klasör') }}</label>
            <input id="df-folder" wire:model="f.folder" class="np-input font-mono" placeholder="{{ gethostname() }}" spellcheck="false">
            <span class="text-[11px] np-muted">{{ __('Boş bırakırsan sunucu adı kullanılır. Her sunucu kendi klasörüne yazar.') }}</span></div>
    @endif
</div>
<label class="flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model.live="f.enabled" class="mt-1">
    <span><span class="block text-sm font-semibold">{{ __('Her gün otomatik yedekle') }}</span><span class="block text-[13px] np-muted">{{ __('Kapalıyken yalnızca "Şimdi yedekle" ile gönderilir.') }}</span></span></label>
<div class="grid gap-3 sm:grid-cols-4">
    <div class="flex flex-col gap-1.5"><label for="df-time" class="text-[12px] font-semibold np-muted">{{ __('Saat') }}</label><input id="df-time" type="time" wire:model="f.time" class="np-input font-mono"></div>
    <div class="flex flex-col gap-1.5"><label for="df-d" class="text-[12px] font-semibold np-muted">{{ __('Günlük kopya') }}</label><input id="df-d" type="number" min="0" max="90" wire:model="f.keep_daily" class="np-input font-mono"></div>
    <div class="flex flex-col gap-1.5"><label for="df-w" class="text-[12px] font-semibold np-muted">{{ __('Haftalık kopya') }}</label><input id="df-w" type="number" min="0" max="52" wire:model="f.keep_weekly" class="np-input font-mono"></div>
    <div class="flex flex-col gap-1.5"><label for="df-m" class="text-[12px] font-semibold np-muted">{{ __('Aylık kopya') }}</label><input id="df-m" type="number" min="0" max="36" wire:model="f.keep_monthly" class="np-input font-mono"></div>
</div>
<p class="-mt-2 text-[12px] np-muted">{{ __('Yalnızca değişen kısım gönderildiği için çok kopya tutmak bulutta az yer kaplar.') }}</p>
@unless (\App\Support\Panel::isUser()) {{-- müşteri: yalnızca kendi hesabı (NoneCore zorlar) --}}
<fieldset class="flex flex-col gap-2"><legend class="mb-1 text-sm font-semibold">{{ __('Neler gönderilsin') }}</legend>
    <label class="flex cursor-pointer items-center gap-3"><input type="radio" wire:model.live="f.all_accounts" value="1" @checked($f['all_accounts'])><span class="text-sm">{{ __('Sunucu yedeğine dahil tüm hesaplar') }}</span></label>
    <label class="flex cursor-pointer items-center gap-3"><input type="radio" wire:model.live="f.all_accounts" value="" @checked(! $f['all_accounts'])><span class="text-sm">{{ __('Seçtiğim hesaplar') }}</span></label>
    @if (! $f['all_accounts'])
        <div class="grid max-h-[180px] gap-1 overflow-y-auto rounded-xl border p-2 sm:grid-cols-3" style="border-color:var(--border)">
            @foreach ($st['accounts'] ?? [] as $a)
                <label wire:key="dfa-{{ $a }}" class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1 text-sm"><input type="checkbox" wire:model="f.accounts" value="{{ $a }}"><span class="font-mono">{{ $a }}</span></label>
            @endforeach
        </div>
    @endif
    <label class="flex cursor-pointer items-center gap-3"><input type="checkbox" wire:model="f.server"><span class="text-sm">{{ __('Sunucu ayarları (yeni sunucuya taşımak için)') }}</span></label>
</fieldset>
@endunless
