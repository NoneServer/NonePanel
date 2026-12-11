<div>
    <h1 class="text-[26px] font-bold tracking-[-0.5px]">{{ __('İki adımlı doğrulama') }}</h1>
    @if ($showRecovery)
        <p class="mb-5 mt-2 text-[15px]" style="color:#A9A5BA">{{ __('Kurulum tamam. Bu kurtarma kodlarını güvenli bir yere kaydet: telefonunu kaybedersen giriş için bunlar gerekecek. Her kod bir kez kullanılır ve bir daha gösterilmez.') }}</p>
        <div class="grid grid-cols-2 gap-2 rounded-2xl p-4 font-mono text-sm" style="background:#211E2C">
            @foreach ($codes as $c)<span>{{ $c }}</span>@endforeach
        </div>
        <a href="{{ route('dashboard') }}" class="np-btn np-btn-primary mt-6 flex h-[52px] items-center justify-center text-base">{{ __('Kodları kaydettim, panele geç') }}</a>
    @elseif (! $enabled)
        <p class="mb-7 mt-2 text-[15px]" style="color:#A9A5BA">{{ __('Root panelde iki adımlı doğrulama zorunlu. Google Authenticator, Microsoft Authenticator, Aegis gibi bir uygulamayla kuracağız.') }}</p>
        <button type="button" wire:click="enable" class="np-btn np-btn-primary h-[52px] w-full text-base">{{ __('Kuruluma başla') }}</button>
    @else
        <p class="mb-5 mt-2 text-[15px]" style="color:#A9A5BA">{{ __('Uygulamanla bu kodu tara, ardından uygulamanın gösterdiği 6 haneli kodu gir.') }}</p>
        <div class="mx-auto mb-4 w-fit rounded-2xl bg-white p-3">{!! $qr !!}</div>
        <details class="mb-5 text-center text-xs" style="color:#A9A5BA">
            <summary class="cursor-pointer">{{ __('Tarayamıyor musun? Anahtarı elle gir') }}</summary>
            <p class="mt-2 break-all font-mono text-sm tracking-[2px]" style="color:#F4F3F8">{{ trim(chunk_split($secret, 4, ' ')) }}</p>
            <p class="mt-1">{{ __('Uygulamada "Zamana dayalı (TOTP)", 6 hane, 30 saniye seçili olmalı. Bu anahtarı kimseyle paylaşma.') }}</p>
        </details>
        <form wire:submit="confirm" class="flex flex-col gap-3">
            <label for="code" class="text-[13px] font-semibold" style="color:#D6D3E2">{{ __('Doğrulama kodu') }}</label>
            <input id="code" wire:model="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" x-on:input="$el.value = $el.value.replace(/\D/g, '').slice(0, 6)" class="np-input font-mono text-xl tracking-[8px]" style="background:#211E2C;border-color:rgba(255,255,255,.12);color:#F4F3F8">
            @error('code')<p class="text-[13px] font-semibold" style="color:#FF7A7F" role="alert">{{ $message }}</p>@enderror
            <button type="submit" class="np-btn np-btn-primary h-[52px] text-base">{{ __('Doğrula ve etkinleştir') }}</button>
        </form>
    @endif
</div>
