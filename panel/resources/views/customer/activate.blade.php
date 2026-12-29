<x-layouts.guest title="{{ __('Parolanı belirle') }}" :customer="true">
    @if (! $account)
        <h1 class="text-[28px] font-bold tracking-[-0.5px]">{{ __('Bağlantı geçersiz') }}</h1>
        <p class="mt-2 text-[15px]" style="color:#A9A5BA">{{ __('Bu bağlantı kullanılmış ya da süresi dolmuş. Hizmet sağlayıcından yeni bir bağlantı iste ya da parolanı biliyorsan giriş yap.') }}</p>
        <a href="{{ route('u.login') }}" class="np-btn np-btn-primary mt-7 h-[52px] text-base">{{ __('Giriş sayfası') }}</a>
    @else
        <h1 class="text-[28px] font-bold tracking-[-0.5px]">{{ __('Parolanı belirle') }}</h1>
        <p class="mb-7 mt-2 text-[15px]" style="color:#A9A5BA">{{ __(':d hesabın hazır. Kullanıcı adın: :u. Bu parola müşteri paneli ve SFTP için kullanılır.', ['d' => $account->domain, 'u' => $account->username]) }}</p>
        <form method="POST" action="{{ route('u.activate.post', $token) }}" class="flex flex-col gap-[18px]">
            @csrf
            <input type="text" name="username" value="{{ $account->username }}" autocomplete="username" class="hidden" readonly tabindex="-1" aria-hidden="true">
            <div class="flex flex-col gap-2">
                <label for="password" class="text-[13px] font-semibold" style="color:#D6D3E2">{{ __('Yeni parola') }}</label>
                <input id="password" name="password" type="password" autocomplete="new-password" required minlength="{{ \App\Support\PasswordPolicy::min('customer') }}" autofocus class="np-input" style="background:#211E2C;border-color:rgba(255,255,255,.12);color:#F4F3F8">
            </div>
            <div class="flex flex-col gap-2">
                <label for="password_confirmation" class="text-[13px] font-semibold" style="color:#D6D3E2">{{ __('Yeni parola (tekrar)') }}</label>
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required class="np-input" style="background:#211E2C;border-color:rgba(255,255,255,.12);color:#F4F3F8">
            </div>
            @error('password')<p class="text-[13px] font-semibold" style="color:#FF7A7F" role="alert">{{ $message }}</p>@enderror
            <button type="submit" class="np-btn np-btn-primary h-[52px] text-base">{{ __('Parolayı kaydet') }}</button>
        </form>
        <p class="mt-6 text-[13px]" style="color:#A9A5BA">{{ __('Bağlantı tek kullanımlıktır. En az :n karakter, harf ve rakam; tahmin edilmesi zor bir parola seç.', ['n' => \App\Support\PasswordPolicy::min('customer')]) }}</p>
    @endif
</x-layouts.guest>
