<x-layouts.guest title="{{ __('Müşteri paneli') }}" :customer="true">
    <h1 class="text-[28px] font-bold tracking-[-0.5px]">{{ __('Hoş geldin') }}</h1>
    <p class="mb-7 mt-2 text-[15px]" style="color:#A9A5BA">{{ __('Hosting hesabının paneline giriş') }}</p>
    <form method="POST" action="{{ route('u.login.post') }}" class="flex flex-col gap-[18px]">
        @csrf
        <div class="flex flex-col gap-2">
            <label for="login" class="text-[13px] font-semibold" style="color:#D6D3E2">{{ __('Kullanıcı adı ya da alan adı') }}</label>
            <input id="login" name="login" value="{{ old('login') }}" autocomplete="username" required autofocus autocapitalize="none" spellcheck="false" class="np-input" style="background:#211E2C;border-color:rgba(255,255,255,.12);color:#F4F3F8">
        </div>
        <div class="flex flex-col gap-2">
            <label for="password" class="text-[13px] font-semibold" style="color:#D6D3E2">{{ __('Parola') }}</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required class="np-input" style="background:#211E2C;border-color:rgba(255,255,255,.12);color:#F4F3F8">
        </div>
        @if (session('status'))<p class="text-[13px] font-semibold" style="color:#FFC35A" role="status">{{ session('status') }}</p>@endif
        @error('login')<p class="text-[13px] font-semibold" style="color:#FF7A7F" role="alert">{{ $message }}</p>@enderror
        <button type="submit" class="np-btn np-btn-primary h-[52px] text-base">{{ __('Giriş yap') }}</button>
    </form>
    <p class="mt-6 text-[13px]" style="color:#A9A5BA">{{ __('Parola, hesabın açılırken sana verilen SFTP parolasıyla aynıdır. Unuttuysan hizmet sağlayıcından yenilemesini iste.') }}</p>
</x-layouts.guest>
