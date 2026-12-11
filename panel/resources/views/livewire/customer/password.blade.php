@php $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : ''; @endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Parola') }}</h1>
        <p class="mt-1.5 max-w-[720px] text-[15px] np-muted">{{ __('Panel girişi ve SFTP aynı parolayı kullanır; buradan değiştirince ikisi birlikte değişir.') }}</p>
    </section>
    <form wire:submit="save" class="np-card np-rise flex max-w-[560px] flex-col gap-4 !p-6">
        @unless (session()->has('np_impersonator'))
            <div class="flex flex-col gap-2"><label for="p-cur" class="text-[13px] font-semibold">{{ __('Mevcut parola') }}</label>
                <input id="p-cur" type="password" wire:model="current" class="np-input" autocomplete="current-password">{!! $err('current') !!}</div>
        @endunless
        <div class="flex flex-col gap-2"><label for="p-new" class="text-[13px] font-semibold">{{ __('Yeni parola') }}</label>
            <input id="p-new" type="password" wire:model="password" class="np-input" autocomplete="new-password">
            <p class="text-[12px] np-muted">{{ __('En az 12 karakter; en az bir harf ve bir rakam.') }}</p>{!! $err('password') !!}</div>
        <div class="flex flex-col gap-2"><label for="p-rep" class="text-[13px] font-semibold">{{ __('Yeni parola (tekrar)') }}</label>
            <input id="p-rep" type="password" wire:model="password_confirmation" class="np-input" autocomplete="new-password"></div>
        <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Parolayı değiştir') }}</button></div>
    </form>
</div>
