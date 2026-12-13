@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
@endphp
<div class="flex flex-col gap-5"
     x-data="npTerminal" data-not-live="{{ __('Terminal bağlı değil; komut panoya kopyalandı.') }}"
     x-on:np-term-open.window="start($event.detail.token)"
     x-on:livewire:navigating.window="cleanup()">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Terminal') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ $isUser
                ? __('Hesabının kabuğu. Yalnızca kendi klasörünü görürsün; php, git gibi sunucudaki araçları kullanabilirsin. 30 dakika işlem yapılmazsa oturum kapanır.')
                : __('Bir hesabın kabuğu (o hesabın kullanıcısı olarak, kendi klasörüne kapalı) ya da sunucunun root kabuğu. 30 dakika işlem yapılmazsa oturum kapanır.') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @unless ($isUser)
                <select wire:model="account" data-np-account class="np-input max-w-[240px]" aria-label="{{ __('Hesap') }}" x-bind:disabled="live">
                    <option value="">{{ __('Hesap seç…') }}</option>
                    @foreach ($accounts as $a)<option value="{{ $a->username }}" @disabled($a->status === 'suspended')>{{ $a->username }} · {{ $a->domain }}</option>@endforeach
                </select>
            @endunless
            <button type="button" x-show="!live" class="np-btn np-btn-primary inline-flex items-center gap-2" x-on:click="connect()" wire:loading.attr="disabled" wire:target="connect"><x-icon name="terminal" :size="16" />{{ __('Bağlan') }}</button>
            @unless ($isUser)
                <button type="button" x-show="!live" wire:click="openRoot" class="np-btn inline-flex items-center gap-2"><x-icon name="shield" :size="16" />{{ __('Sunucu (root) kabuğu') }}</button>
            @endunless
            <button type="button" x-show="live" x-cloak x-on:click="stop()" class="np-btn inline-flex items-center gap-2"><x-icon name="x" :size="16" />{{ __('Bağlantıyı kes') }}</button>
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @php $snippets = collect(config('terminal-snippets'))->map(fn ($list) => array_values(array_filter($list, fn ($c) => $isUser ? $c[3] === 'account' : true)))->filter(fn ($l) => count($l)); @endphp
    <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_320px]">
        <section class="np-card hover:transform-none min-w-0 overflow-hidden !p-3" wire:ignore>
            <div x-ref="screen" class="h-[calc(100vh-290px)] min-h-[360px] w-full" style="background:var(--surface)">
                <div class="flex h-full flex-col items-center justify-center gap-2 text-center np-muted">
                    <x-icon name="terminal" :size="32" />
                    <p class="text-sm">{{ __('Bağlan düğmesine bas; kabuk burada açılır.') }}</p>
                </div>
            </div>
        </section>
        <aside class="np-card hover:transform-none flex max-h-[calc(100vh-260px)] flex-col gap-1 overflow-y-auto !p-4" aria-label="{{ __('Hazır komutlar') }}">
            <h2 class="text-[15px] font-bold">{{ __('Hazır komutlar') }}</h2>
            <p class="mb-2 text-[12px] np-muted">{{ $isUser ? __('Tıkla, komut terminale yazılsın; çalıştırmak için Enter\'a bas.') : __('Tıkla, komut terminale yazılsın; çalıştırmak için Enter\'a bas. "Hesap" komutları hesap kabuğunda, diğerleri root kabuğunda çalışır; {hesap} yerine üstte seçili hesap yazılır.') }}</p>
            @foreach ($snippets as $cat => $list)
                <details class="rounded-xl" @if ($loop->first) open @endif>
                    <summary class="cursor-pointer rounded-xl px-2 py-1.5 text-[13px] font-semibold" style="background:var(--surface-2)">{{ __($cat) }}</summary>
                    <div class="mt-1 flex flex-col">
                        @foreach ($list as [$t, $cmd, $d, $scope, $danger])
                            <button type="button" x-on:click="insert($el)" data-cmd="{{ $cmd }}" class="group flex flex-col items-start gap-0.5 rounded-xl px-2 py-2 text-left hover:bg-[var(--surface-2)]" title="{{ $cmd }}">
                                <span class="flex w-full items-center gap-1.5 text-[13px] font-semibold">{{ __($t) }}
                                    @if ($danger)<span class="np-badge np-badge-warn !px-1.5 !py-0 text-[10px]">{{ __('değiştirir') }}</span>@endif
                                    @if (! $isUser && $scope === 'account')<span class="np-badge np-badge-off !px-1.5 !py-0 text-[10px]">{{ __('hesap kabuğu') }}</span>@endif</span>
                                <span class="text-[12px] np-muted">{{ __($d) }}</span>
                                <code class="w-full truncate font-mono text-[11px] np-muted">{{ $cmd }}</code>
                            </button>
                        @endforeach
                    </div>
                </details>
            @endforeach
        </aside>
    </div>
    <p class="flex items-start gap-2 text-[13px] np-muted"><x-icon name="shield" :size="15" /><span>{{ $isUser
        ? __('Kabuk kafeste çalışır: diğer hesaplar ve sunucu dosyaları görünmez, sistem dosyaları değiştirilemez; bellek, işlem ve süre sınırlıdır. Yazdıkların kaydedilmez.')
        : __('Hesap kabukları kafeste çalışır (diğer hesaplar görünmez, sistem salt okunur, kaynak sınırlı). Root kabuğu tam yetkilidir; açılması audit kaydına yazılır, yazdıkların kaydedilmez.') }}</span></p>

    @if ($rootModal)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-on:keydown.escape.window="$wire.set('rootModal', false)" wire:key="m-root">
            <form x-on:submit.prevent="connectRoot()" role="dialog" aria-modal="true" aria-labelledby="rt-title" class="np-rise w-full max-w-[440px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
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
