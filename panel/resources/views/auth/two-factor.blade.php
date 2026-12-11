<x-layouts.guest title="{{ __('İki adımlı doğrulama') }}">
    <div x-data="{ recovery: false }">
        <h1 class="text-[28px] font-bold tracking-[-0.5px]">{{ __('İki adımlı doğrulama') }}</h1>
        <p class="mb-7 mt-2 text-[15px]" style="color:#A9A5BA" x-show="!recovery">{{ __('Doğrulama uygulamandaki 6 haneli kodu gir.') }}</p>
        <p class="mb-7 mt-2 text-[15px]" style="color:#A9A5BA" x-show="recovery" x-cloak>{{ __('Kurtarma kodlarından birini gir. Her kod bir kez kullanılır.') }}</p>
        <form method="POST" action="{{ route('two-factor.login') }}" class="flex flex-col gap-[18px]">
            @csrf
            <div class="flex flex-col gap-2" x-show="!recovery">
                <label for="code" class="text-[13px] font-semibold" style="color:#D6D3E2">{{ __('Doğrulama kodu') }}</label>
                <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" autofocus x-on:input="$el.value = $el.value.replace(/\D/g, '').slice(0, 6)" x-bind:disabled="recovery" class="np-input font-mono text-xl tracking-[8px]" style="background:#211E2C;border-color:rgba(255,255,255,.12);color:#F4F3F8">
            </div>
            <div class="flex flex-col gap-2" x-show="recovery" x-cloak>
                <label for="recovery_code" class="text-[13px] font-semibold" style="color:#D6D3E2">{{ __('Kurtarma kodu') }}</label>
                <input id="recovery_code" name="recovery_code" autocomplete="off" x-bind:disabled="!recovery" class="np-input font-mono" style="background:#211E2C;border-color:rgba(255,255,255,.12);color:#F4F3F8">
            </div>
            @if ($errors->any())<p class="text-[13px] font-semibold" style="color:#FF7A7F" role="alert">{{ $errors->first() }}</p>@endif
            <button type="submit" class="np-btn np-btn-primary h-[52px] text-base">{{ __('Doğrula') }}</button>
            <button type="button" class="text-sm font-semibold" style="color:#FF7A7F" x-on:click="recovery = !recovery" x-text="recovery ? @js(__('Doğrulama kodunu kullan')) : @js(__('Kurtarma kodu kullan'))"></button>
        </form>
    </div>
</x-layouts.guest>
