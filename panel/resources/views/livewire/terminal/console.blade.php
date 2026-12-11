@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
@endphp
<div class="flex flex-col gap-5"
     x-data="{ t: null, live: false,
        size() { const el = this.$refs.screen; return { c: Math.max(40, Math.floor((el.clientWidth - 24) / 7.8)), r: Math.max(10, Math.floor((el.clientHeight - 24) / 17)) } },
        async start(token) {
            if (this.t) { this.t.close(); this.t = null }
            const m = await window.npTerminal();
            this.$refs.screen.innerHTML = '';
            this.t = m.open(this.$refs.screen, token, { onOpen: () => this.live = true, onClose: () => { this.live = false; this.$wire.closed() } });
        },
        stop() { if (this.t) { this.t.close(); this.t = null } this.live = false; this.$wire.closed() },
     }"
     x-on:np-term-open.window="start($event.detail.token)"
     x-on:livewire:navigating.window="if (t) { t.close(); t = null }">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Terminal') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ $isUser
                ? __('Hesabının kabuğu. Yalnızca kendi klasörünü görürsün; php, git gibi sunucudaki araçları kullanabilirsin. 30 dakika işlem yapılmazsa oturum kapanır.')
                : __('Bir hesabın kabuğu (o hesabın kullanıcısı olarak, kendi klasörüne kapalı) ya da sunucunun root kabuğu. 30 dakika işlem yapılmazsa oturum kapanır.') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @unless ($isUser)
                <select wire:model="account" class="np-input max-w-[240px]" aria-label="{{ __('Hesap') }}" x-bind:disabled="live">
                    <option value="">{{ __('Hesap seç…') }}</option>
                    @foreach ($accounts as $a)<option value="{{ $a->username }}" @disabled($a->status === 'suspended')>{{ $a->username }} · {{ $a->domain }}</option>@endforeach
                </select>
            @endunless
            <button type="button" x-show="!live" class="np-btn np-btn-primary inline-flex items-center gap-2" x-on:click="const s = size(); $wire.connect(s.c, s.r)" wire:loading.attr="disabled" wire:target="connect"><x-icon name="terminal" :size="16" />{{ __('Bağlan') }}</button>
            @unless ($isUser)
                <button type="button" x-show="!live" wire:click="openRoot" class="np-btn inline-flex items-center gap-2"><x-icon name="shield" :size="16" />{{ __('Sunucu (root) kabuğu') }}</button>
            @endunless
            <button type="button" x-show="live" x-cloak x-on:click="stop()" class="np-btn inline-flex items-center gap-2"><x-icon name="x" :size="16" />{{ __('Bağlantıyı kes') }}</button>
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="np-card overflow-hidden !p-3" wire:ignore>
        <div x-ref="screen" class="h-[calc(100vh-290px)] min-h-[360px] w-full" style="background:var(--surface)">
            <div class="flex h-full flex-col items-center justify-center gap-2 text-center np-muted">
                <x-icon name="terminal" :size="32" />
                <p class="text-sm">{{ __('Bağlan düğmesine bas; kabuk burada açılır.') }}</p>
            </div>
        </div>
    </section>
    <p class="flex items-start gap-2 text-[13px] np-muted"><x-icon name="shield" :size="15" /><span>{{ $isUser
        ? __('Kabuk kafeste çalışır: diğer hesaplar ve sunucu dosyaları görünmez, sistem dosyaları değiştirilemez; bellek, işlem ve süre sınırlıdır. Yazdıkların kaydedilmez.')
        : __('Hesap kabukları kafeste çalışır (diğer hesaplar görünmez, sistem salt okunur, kaynak sınırlı). Root kabuğu tam yetkilidir; açılması audit kaydına yazılır, yazdıkların kaydedilmez.') }}</span></p>

    @if ($rootModal)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-on:keydown.escape.window="$wire.set('rootModal', false)" wire:key="m-root">
            <form x-on:submit.prevent="const s = size(); $wire.connectRoot(s.c, s.r)" role="dialog" aria-modal="true" aria-labelledby="rt-title" class="np-rise w-full max-w-[440px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="rt-title" class="text-xl font-bold">{{ __('Sunucu (root) kabuğu') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Root kabuğu sunucunun tamamında yetkilidir. Devam etmek için kimlik doğrulama uygulamandaki kodu gir.') }}</p>
                <input wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="10" class="np-input mt-5 font-mono text-lg tracking-[0.3em]" placeholder="000000" autofocus aria-label="{{ __('Doğrulama kodu') }}">
                {!! $err('otp') !!}
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('rootModal', false)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="connectRoot">{{ __('Doğrula ve aç') }}</button>
                </div>
            </form>
        </div>
    @endif
</div>
