@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $copy = '$copy($el.dataset.v)'; // CSP uyumlu yardımcı (#108)
    $installed = $status['installed'] ?? false;
    $both = ($status['mode'] ?? 'ftps') === 'both';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ $isUser ? __('FTP hesapları') : __('FTP') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('FTP hesabı bir klasöre kapalıdır ve yalnızca o klasörü görür. Dosyalar hesabın kendi dosyası olarak yazılır, disk kotasına sayılır. Mümkünse SFTP kullan; FTP yalnızca eski programlar için.') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @unless ($isUser)
                @if ($installed)<button type="button" wire:click="open('mode')" class="np-btn">{{ __('Bağlantı türü') }}</button>@endif
                <select wire:model.live="account" class="np-input max-w-[220px]" aria-label="{{ __('Hesap') }}"><option value="">{{ __('Hesap seç…') }}</option>@foreach ($accounts as $a)<option value="{{ $a }}">{{ $a }}</option>@endforeach</select>
            @endunless
            @if ($installed && $account !== '')
                <button type="button" wire:click="open('add')" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled($limit !== -1 && count($users) >= $limit)><x-icon name="plus" :size="16" />{{ __('FTP hesabı ekle') }}</button>
            @endif
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if (! $installed)
        <div class="np-card flex flex-col items-center gap-2 py-12 text-center">
            <span class="np-muted"><x-icon name="folder" :size="32" /></span>
            <h2 class="text-lg font-bold">{{ $isUser ? __('FTP şu an kullanılamıyor') : __('FTP sunucusu kurulu değil') }}</h2>
            <p class="max-w-[480px] text-sm np-muted">{{ $isUser ? __('Dosyalarını SFTP ile ya da Dosya yöneticisinden yükleyebilirsin.') : __('Servisler → Bileşenler sayfasından "FTP sunucusu"nu kur.') }}</p>
            @unless ($isUser)<a href="{{ route('services.components') }}" wire:navigate class="np-btn np-btn-primary mt-2">{{ __('Bileşenler') }}</a>@endunless
        </div>
    @elseif ($account === '')
        <div class="np-card py-12 text-center text-sm np-muted">{{ __('FTP hesaplarını görmek için bir hesap seç.') }}</div>
    @else
        <section class="np-card grid gap-4 !p-5 text-[13px] sm:grid-cols-4">
            <div><div class="np-muted">{{ __('Sunucu') }}</div><div class="font-mono font-semibold">{{ $host }}</div></div>
            <div><div class="np-muted">{{ __('Port') }}</div><div class="font-mono font-semibold">21</div></div>
            <div><div class="np-muted">{{ __('Şifreleme') }}</div><div class="font-semibold">{{ $both ? __('FTPS önerilir (düz FTP de açık)') : __('Zorunlu: açık TLS (FTPS)') }}</div></div>
            <div><div class="np-muted">{{ __('Pasif portlar') }}</div><div class="font-mono font-semibold">{{ $status['passive'] ?? '' }}</div></div>
            <p class="np-muted sm:col-span-4">{{ __('FileZilla\'da: Şifreleme "Açık TLS üzerinden FTP gerektir", aktarım modu "Pasif". Alan adının SSL sertifikası varsa FTP de onu kullanır, uyarı çıkmaz; yoksa ilk seferde sertifikayı onaylaman istenir ("Bu sertifikaya her zaman güven").') }}@if ($server && $server !== $host) {{ __('Uyarı istemiyorsan sunucu adıyla bağlan: :s', ['s' => $server]) }}@endif</p>
        </section>

        <section class="flex flex-col gap-2.5">
            <p class="text-[13px] np-muted">{{ $limit === -1 ? __(':n FTP hesabı', ['n' => count($users)]) : __(':n / :l FTP hesabı', ['n' => count($users), 'l' => $limit]) }}</p>
            @forelse ($users as $u)
                <article wire:key="f-{{ $u['login'] }}" class="np-card np-rise flex flex-wrap items-center gap-3 !p-5">
                    <span class="grid h-9 w-9 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="folder" :size="16" /></span>
                    <div class="min-w-0 flex-1"><div class="font-mono font-semibold">{{ $u['login'] }}</div>
                        <div class="text-[13px] np-muted">{{ __('Klasör') }}: <span class="font-mono">~/{{ $u['dir'] }}</span></div></div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" wire:click="open('password', @js($u['login']))" class="np-btn !py-2 text-[13px]">{{ __('Yeni parola') }}</button>
                        <button type="button" wire:click="open('dir', @js($u['login']))" class="np-btn !py-2 text-[13px]">{{ __('Klasör') }}</button>
                        <button type="button" wire:click="open('delete', @js($u['login']))" class="np-btn !px-2.5 !py-2" aria-label="{{ __(':n sil', ['n' => $u['login']]) }}"><x-icon name="trash" :size="15" /></button>
                    </div>
                </article>
            @empty
                <div class="np-card py-10 text-center text-sm np-muted">{{ __('Henüz FTP hesabı yok.') }}</div>
            @endforelse
        </section>
    @endif

    @if ($modal)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[10vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-{{ $modal }}">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="fm-t" class="np-rise w-full max-w-[520px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="fm-t" class="text-xl font-bold">{{ ['mode' => __('Bağlantı türü'), 'add' => __('FTP hesabı ekle'), 'password' => __('Yeni parola'), 'dir' => __('Klasör'), 'delete' => __('FTP hesabını sil')][$modal] ?? '' }}</h2>
                @if ($target)<p class="mt-1 font-mono text-sm np-muted">{{ $target }}</p>@endif
                <div class="mt-5 flex flex-col gap-3">
                    @if ($modal === 'mode')
                        <label class="flex cursor-pointer items-start gap-3"><input type="radio" wire:model.live="mMode" value="ftps" class="mt-1"><span><span class="block text-sm font-semibold">{{ __('Yalnızca FTPS (önerilen)') }}</span><span class="block text-[13px] np-muted">{{ __('Parola ve dosyalar her zaman şifreli gider.') }}</span></span></label>
                        <label class="flex cursor-pointer items-start gap-3"><input type="radio" wire:model.live="mMode" value="both" class="mt-1"><span><span class="block text-sm font-semibold">{{ __('FTP + FTPS') }}</span><span class="block text-[13px] np-muted">{{ __('Şifrelemeyi desteklemeyen eski programlar için.') }}</span></span></label>
                        @if ($mMode === 'both')<div class="rounded-xl px-4 py-3 text-[13px]" style="background:var(--warning-soft)">{{ __('Düz FTP\'de parola ve dosyalar ağda şifrelenmeden gider; aynı ağdaki biri görebilir.') }}</div>@endif
                    @elseif ($modal === 'add')
                        <label for="f-n" class="text-[12px] font-semibold np-muted">{{ __('Kullanıcı adı') }}</label>
                        <div class="flex items-center gap-1"><input id="f-n" wire:model="mName" class="np-input font-mono" placeholder="web" spellcheck="false" autocapitalize="none" autofocus><span class="shrink-0 font-mono text-sm np-muted">{{ '@'.($isUser ? auth('customer')->user()->domain : (\App\Models\Account::where('username', $account)->value('domain') ?? '')) }}</span></div>
                    @endif
                    @if (in_array($modal, ['add', 'dir'], true))
                        <label for="f-d" class="text-[12px] font-semibold np-muted">{{ __('Klasör (ana klasöre göre)') }}</label>
                        <div class="flex items-center gap-1"><span class="font-mono np-muted">~/</span><input id="f-d" wire:model="mDir" class="np-input font-mono" spellcheck="false" placeholder="public_html"></div>
                        <span class="text-[12px] np-muted">{{ __('Boş bırakırsan ana klasörün tamamı. Klasör var olmalı.') }}</span>
                    @endif
                    @if (in_array($modal, ['add', 'password'], true))
                        <label for="f-p" class="text-[12px] font-semibold np-muted">{{ __('Parola') }}</label>
                        <div class="flex gap-2"><input id="f-p" wire:model="mPassword" class="np-input font-mono" autocomplete="new-password" spellcheck="false">
                            <button type="button" wire:click="$set('mPassword', @js(\App\Livewire\Ftp\Accounts::password()))" class="np-btn shrink-0" aria-label="{{ __('Yeni parola üret') }}"><x-icon name="refresh" :size="15" /></button></div>
                        <span class="text-[12px] np-muted">{{ __('En az 10 karakter. Panelde saklanmaz; kaydettikten sonra bir kez gösterilir.') }}</span>
                    @endif
                    @if ($modal === 'delete')
                        <p class="text-sm np-muted">{{ __('Bu FTP hesabıyla bir daha bağlanılamaz. Klasördeki dosyalar silinmez.') }}</p>
                    @endif
                    {!! $err('modal') !!}
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $modal === 'delete' ? __('Sil') : __('Kaydet') }}</button>
                </div>
            </form>
        </div>
    @endif

    @if ($shown)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" wire:key="m-shown">
            <div role="dialog" aria-modal="true" aria-labelledby="sh-t" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true" x-data>
                <h2 id="sh-t" class="text-xl font-bold">{{ __('FTP bilgileri') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Parola yalnızca şimdi gösterilir.') }}</p>
                <dl class="mt-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 rounded-xl p-4 text-sm" style="background:var(--surface-2)">
                    <dt class="np-muted">{{ __('Sunucu') }}</dt><dd class="font-mono">{{ $host }}</dd>
                    <dt class="np-muted">{{ __('Kullanıcı') }}</dt><dd class="font-mono">{{ $shown['login'] }}</dd>
                    <dt class="np-muted">{{ __('Parola') }}</dt><dd class="break-all font-mono font-semibold">{{ $shown['password'] }}</dd>
                </dl>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" class="np-btn" data-v="{{ $shown['password'] }}" x-on:click="{{ $copy }}">{{ __('Parolayı kopyala') }}</button>
                    <button type="button" wire:click="$set('shown', null)" class="np-btn np-btn-primary">{{ __('Tamam') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
