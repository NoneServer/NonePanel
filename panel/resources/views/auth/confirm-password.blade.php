<x-layouts.guest title="{{ __('Parolanı doğrula') }}">
    <h1 class="text-[28px] font-bold tracking-[-0.5px]">{{ __('Parolanı doğrula') }}</h1>
    <p class="mb-7 mt-2 text-[15px]" style="color:#A9A5BA">{{ __('Güvenlik ayarlarına devam etmek için parolanı tekrar gir.') }}</p>
    <form method="POST" action="{{ route('password.confirm') }}" class="flex flex-col gap-[18px]">
        @csrf
        <input name="password" type="password" autocomplete="current-password" required autofocus aria-label="{{ __('Parola') }}" class="np-input" style="background:#211E2C;border-color:rgba(255,255,255,.12);color:#F4F3F8">
        @error('password')<p class="text-[13px] font-semibold" style="color:#FF7A7F" role="alert">{{ $message }}</p>@enderror
        <button type="submit" class="np-btn np-btn-primary h-[52px] text-base">{{ __('Doğrula') }}</button>
    </form>
</x-layouts.guest>
