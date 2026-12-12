<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Parola politikası') }}</h1>
        <p class="mt-1.5 max-w-[800px] text-[15px] np-muted">{{ __('Yönetici parolaları ile müşteri parolaları (panel/SFTP ve FTP) için kurallar. Var olan parolalar etkilenmez; kurallar yeni belirlenen parolalarda geçerli. Panelin ürettiği parolalar her zaman kurallara uyar.') }}</p>
    </section>

    <form wire:submit="save" class="np-card np-rise flex max-w-[760px] flex-col gap-5 !p-6">
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="flex flex-col gap-1.5"><label for="p-a" class="text-[13px] font-semibold">{{ __('Yönetici: en az uzunluk') }}</label>
                <input id="p-a" type="number" min="12" max="64" wire:model="adminMin" class="np-input">@error('adminMin')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
            <div class="flex flex-col gap-1.5"><label for="p-c" class="text-[13px] font-semibold">{{ __('Müşteri: en az uzunluk') }}</label>
                <input id="p-c" type="number" min="12" max="64" wire:model="customerMin" class="np-input">@error('customerMin')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
        </div>
        <p class="-mt-2 text-[12px] np-muted">{{ __('En az 12 (SFTP ve sistem tarafının alt sınırı). Harf ve rakam her zaman zorunlu. Uzunluk, karmaşıklıktan daha çok koruma sağlar.') }}</p>
        <div class="flex flex-col gap-3 text-sm">
            <label class="flex items-start gap-2.5"><input type="checkbox" wire:model="mixedCase" class="mt-1"><span><span class="font-semibold">{{ __('Büyük ve küçük harf zorunlu') }}</span></span></label>
            <label class="flex items-start gap-2.5"><input type="checkbox" wire:model="symbols" class="mt-1"><span><span class="font-semibold">{{ __('Sembol zorunlu') }}</span> <span class="np-muted">{{ __('(! ? # gibi; iki nokta kullanılamaz)') }}</span></span></label>
            <label class="flex items-start gap-2.5"><input type="checkbox" wire:model="blockWeak" class="mt-1"><span><span class="font-semibold">{{ __('Zayıf parolaları engelle') }}</span><br><span class="text-[12px] np-muted">{{ __('Kullanıcı adı, alan adı ya da e-posta içeren; yaygın kelime (parola, admin, takım ve şehir adları…) üzerine kurulu; 123456 / qwerty gibi diziler içeren parolalar reddedilir.') }}</span></span></label>
            <label class="flex items-start gap-2.5"><input type="checkbox" wire:model="pwned" class="mt-1"><span><span class="font-semibold">{{ __('Sızmış parolaları engelle') }}</span><br><span class="text-[12px] np-muted">{{ __('Parola, veri sızıntılarında görülmüş parolalar listesinde (HaveIBeenPwned) aranır. Parolanın kendisi gönderilmez: yalnızca SHA-1 özetinin ilk 5 karakteri gider. Servise ulaşılamazsa parola reddedilmez.') }}</span></span></label>
        </div>
        <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary">{{ __('Kaydet') }}</button></div>
    </form>

    <section class="np-card np-rise flex max-w-[760px] flex-col gap-4 !p-6">
        <h2 class="text-[16px] font-bold">{{ __('Geçerli kurallar') }}</h2>
        <dl class="grid gap-2 text-sm sm:grid-cols-[140px_1fr]">
            <dt class="font-semibold">{{ __('Yönetici') }}</dt><dd class="np-muted">{{ $adminDesc }}</dd>
            <dt class="font-semibold">{{ __('Müşteri') }}</dt><dd class="np-muted">{{ $customerDesc }}</dd>
        </dl>
        <form wire:submit="check" class="flex flex-col gap-2">
            <label for="p-t" class="text-[13px] font-semibold">{{ __('Bir parolayı dene') }}</label>
            <div class="flex flex-wrap gap-2">
                <input id="p-t" type="text" wire:model="try" class="np-input min-w-0 flex-1 font-mono" autocomplete="off" spellcheck="false">
                <select wire:model="tryFor" class="np-input w-auto" aria-label="{{ __('Kimin için') }}"><option value="customer">{{ __('Müşteri') }}</option><option value="admin">{{ __('Yönetici') }}</option></select>
                <button type="submit" class="np-btn" wire:loading.attr="disabled" wire:target="check">{{ __('Dene') }}</button>
            </div>
            <span class="text-[12px] np-muted">{{ __('Deneme kaydedilmez. Örnek kullanıcı adı "ornekhesap", alan adı "ornek-site.com" sayılır.') }}</span>
            @if ($tryResult)
                <div role="status" class="mt-1 rounded-xl p-3 text-sm" style="{{ $tryResult['ok'] ? 'background:var(--success-soft);color:var(--success)' : 'background:var(--accent-soft);color:var(--accent-text)' }}">
                    @if ($tryResult['ok']){{ __('Bu parola kurallara uyuyor.') }}@else<ul class="flex flex-col gap-1">@foreach ($tryResult['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
                </div>
            @endif
        </form>
    </section>
</div>
