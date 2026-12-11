<x-layouts.guest title="{{ __('Giriş') }}">
    <h1 class="text-[28px] font-bold tracking-[-0.5px]">{{ __('Tekrar hoş geldin') }}</h1>
    <p class="mb-7 mt-2 text-[15px]" style="color:#A9A5BA">{{ __(':host yönetim paneli', ['host' => gethostname()]) }}</p>
    <form method="POST" action="{{ route('login') }}" class="flex flex-col gap-[18px]">
        @csrf
        <div class="flex flex-col gap-2">
            <label for="email" class="text-[13px] font-semibold" style="color:#D6D3E2">{{ __('E-posta') }}</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus class="np-input" style="background:#211E2C;border-color:rgba(255,255,255,.12);color:#F4F3F8">
        </div>
        <div class="flex flex-col gap-2">
            <label for="password" class="text-[13px] font-semibold" style="color:#D6D3E2">{{ __('Parola') }}</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required class="np-input" style="background:#211E2C;border-color:rgba(255,255,255,.12);color:#F4F3F8">
        </div>
        @if (session('status'))<p class="text-[13px] font-semibold" style="color:#FFC35A" role="status">{{ session('status') }}</p>@endif
        @error('email')<p class="text-[13px] font-semibold" style="color:#FF7A7F" role="alert">{{ $message }}</p>@enderror
        <label class="flex items-center gap-2.5 text-sm" style="color:#D6D3E2"><input type="checkbox" name="remember" class="h-[18px] w-[18px]" style="accent-color:#F0353D">{{ __('Bu cihazı hatırla') }}</label>
        <button type="submit" class="np-btn np-btn-primary h-[52px] text-base">{{ __('Devam et') }}</button>
    </form>
    <div class="mt-6 flex items-center gap-2.5 rounded-[14px] p-3.5 text-[13px] font-semibold" style="background:rgba(61,214,140,.1);color:#3DD68C"><x-icon name="shield" />{{ __('Sonraki adımda iki adımlı doğrulama kodu istenecek') }}</div>
</x-layouts.guest>
