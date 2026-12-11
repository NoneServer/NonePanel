<x-layouts.guest title="{{ __('İki aşamalı doğrulama') }}" :customer="true">
    <div x-data="{ rec: false }">
        <h1 class="text-[28px] font-bold tracking-[-0.5px]">{{ __('İki aşamalı doğrulama') }}</h1>
        <p class="mb-7 mt-2 text-[15px]" style="color:#A9A5BA" x-show="!rec">{{ __('Kimlik doğrulama uygulamandaki 6 haneli kodu gir.') }}</p>
        <p class="mb-7 mt-2 text-[15px]" style="color:#A9A5BA" x-show="rec" x-cloak>{{ __('Telefonuna erişemiyorsan kaydettiğin kurtarma kodlarından birini gir. Her kod bir kez kullanılır.') }}</p>
        <form method="POST" action="{{ route('u.login.2fa.post') }}" class="flex flex-col gap-[18px]">
            @csrf
            <input name="code" x-bind:inputmode="rec ? 'text' : 'numeric'" autocomplete="one-time-code" required autofocus autocapitalize="none" spellcheck="false"
                   class="np-input font-mono text-lg tracking-[4px]" style="background:#211E2C;border-color:rgba(255,255,255,.12);color:#F4F3F8"
                   x-bind:placeholder="rec ? 'xxxxx-xxxxx' : '000000'" aria-label="{{ __('Doğrulama kodu') }}">
            @error('code')<p class="text-[13px] font-semibold" style="color:#FF7A7F" role="alert">{{ $message }}</p>@enderror
            <button type="submit" class="np-btn np-btn-primary h-[52px] text-base">{{ __('Doğrula') }}</button>
        </form>
        <div class="mt-6 flex justify-between text-[13px]" style="color:#A9A5BA">
            <button type="button" class="underline" x-on:click="rec = !rec" x-text="rec ? @js(__('Uygulama kodunu kullan')) : @js(__('Kurtarma kodu kullan'))"></button>
            <a href="{{ route('u.login') }}" class="underline">{{ __('Girişe dön') }}</a>
        </div>
    </div>
</x-layouts.guest>
