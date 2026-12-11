<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">phpMyAdmin</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Bir hesabın veritabanlarını tarayıcıda yönet. "Aç" o hesap için 2 saatlik geçici bir veritabanı kullanıcısı oluşturur ve phpMyAdmin\'e parolasız girer; bu kullanıcı yalnızca o hesabın veritabanlarını görür.') }}</p>
        </div>
        @if ($installed)<a href="/phpmyadmin/index.php?server=2" target="_blank" rel="noopener" class="np-btn inline-flex items-center gap-2"><x-icon name="external" :size="16" />{{ __('Kullanıcı adı ve parolayla gir') }}</a>@endif
    </section>

    @unless ($installed)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--warning)"><span style="color:var(--warning)"><x-icon name="alert" :size="22" /></span>
            <div class="text-sm">{!! \App\Support\Locale::html('phpMyAdmin kurulu değil. Sunucuda :cmd ile kurulabilir.', ['cmd' => '<span class="font-mono">bash installer/steps/55-phpmyadmin.sh</span>']) !!}</div></div>
    @endunless

    @if ($installed)
        <article class="np-card np-rise flex flex-wrap items-center gap-4 !p-5" style="border-color:var(--warning)">
            <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--warning-soft);color:var(--warning)"><x-icon name="shield" :size="18" /></span>
            <div class="min-w-0 flex-1">
                <div class="font-bold">{{ __('Tüm veritabanları (sunucu yöneticisi)') }}</div>
                <div class="text-[13px] np-muted">{{ __('Sunucudaki bütün veritabanlarını ve veritabanı kullanıcılarını görür. 1 saatlik geçici kullanıcı; açmak için iki adımlı doğrulama kodu gerekir.') }}@if ($active['*'] ?? 0) · {{ __(':n açık phpMyAdmin oturumu', ['n' => $active['*']]) }}@endif</div>
            </div>
            <button type="button" wire:click="openRoot" class="np-btn inline-flex items-center gap-2"><x-icon name="key" :size="16" />{{ __('Yönetici olarak aç') }}</button>
        </article>
    @endif

    <div class="relative max-w-[420px]">
        <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="17" /></span>
        <input wire:model.live.debounce.250ms="q" value="{{ $q }}" class="np-input !pl-11" placeholder="{{ __('Hesap ara') }}" aria-label="{{ __('Ara') }}">
    </div>

    <section class="flex flex-col gap-3">
        @forelse ($accounts as $a)
            <article wire:key="pma-{{ $a->username }}" class="np-card np-rise flex flex-wrap items-center gap-4 !p-5">
                <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="db" :size="18" /></span>
                <div class="min-w-0 flex-1">
                    <div class="font-bold">{{ $a->domain }}</div>
                    <div class="text-[13px] np-muted"><span class="font-mono">{{ $a->username }}_*</span>@if ($a->status === 'suspended') · {{ __('hesap askıda') }}@endif @if ($active[$a->username] ?? 0) · {{ __(':n açık phpMyAdmin oturumu', ['n' => $active[$a->username]]) }}@endif</div>
                </div>
                <form method="POST" action="{{ route('mysql.phpmyadmin.open') }}" target="_blank">
                    @csrf
                    <input type="hidden" name="account" value="{{ $a->username }}">
                    <button type="submit" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled(! $installed)><x-icon name="external" :size="16" />{{ __('Aç') }}</button>
                </form>
            </article>
        @empty
            <div class="np-card py-12 text-center text-sm np-muted">{{ $q !== '' ? __('Eşleşen hesap yok') : __('Henüz hesap yok.') }}</div>
        @endforelse
    </section>

    <p class="flex items-start gap-2 text-[13px] np-muted"><x-icon name="shield" :size="15" /><span>{{ __('phpMyAdmin yalnızca panel adresinden ve panele giriş yapmışken açılır; sitelerin adreslerinde yayınlanmaz. MariaDB root parolası hiçbir zaman kullanılmaz; yönetici girişi de geçici bir kullanıcıyla yapılır.') }}</span></p>
    @if ($rootModal)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('rootModal', false)" wire:key="pma-root">
            <div role="dialog" aria-modal="true" aria-labelledby="pr-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <div class="grid h-12 w-12 place-items-center rounded-[14px]" style="background:var(--warning-soft);color:var(--warning)"><x-icon name="shield" :size="24" /></div>
                <h2 id="pr-title" class="mb-2 mt-4 text-xl font-bold">{{ __('Tüm veritabanlarını aç') }}</h2>
                @if (! $rootReady)
                    <p class="text-sm leading-relaxed np-muted">{{ __('Bu oturum bütün müşterilerin veritabanlarını değiştirebilir ve silebilir. Devam etmek için iki adımlı doğrulama kodunu gir.') }}</p>
                    <form wire:submit="verifyRoot" wire:key="pr-step-otp" class="mt-4 flex flex-col gap-2">
                        <label for="pr-otp" class="text-[13px] font-semibold">{{ __('İki adımlı doğrulama kodu') }}</label>
                        <input id="pr-otp" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" x-on:input="$el.value = $el.value.replace(/\D/g, '').slice(0, 6)" class="np-input font-mono text-lg tracking-[6px]" autofocus>
                        @error('otp')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                        <div class="mt-4 flex justify-end gap-2">
                            <button type="button" wire:click="$set('rootModal', false)" class="np-btn">{{ __('Vazgeç') }}</button>
                            <button type="submit" class="np-btn np-btn-primary"><span wire:loading.remove wire:target="verifyRoot">{{ __('Doğrula') }}</span><span wire:loading wire:target="verifyRoot">{{ __('Çalışıyor…') }}</span></button>
                        </div>
                    </form>
                @else
                    <p class="text-sm leading-relaxed np-muted">{{ __('Kod doğrulandı. phpMyAdmin yeni sekmede açılacak; bu onay 2 dakika ve tek giriş için geçerli.') }}</p>
                    {{-- ayrı wire:key: Livewire bu formu kod formunun yerine "eşleştirip" kod kutusunun değerini gizli alanlara taşımasın --}}
                    <form method="POST" wire:key="pr-step-open-{{ $rootNonce }}" action="{{ route('mysql.phpmyadmin.open', ['nonce' => $rootNonce]) }}" target="_blank" class="mt-5 flex justify-end gap-2" x-on:submit="setTimeout(() => $wire.set('rootModal', false), 300)">
                        @csrf
                        <input type="hidden" name="account" value="*">
                        <button type="button" wire:click="$set('rootModal', false)" class="np-btn">{{ __('Kapat') }}</button>
                        <button type="submit" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="external" :size="16" />{{ __('phpMyAdmin\'i aç') }}</button>
                    </form>
                @endif
            </div>
        </div>
    @endif
</div>
