@php $lv = ['critical' => [__('kritik'), 'var(--accent-text)', 'var(--accent-soft)'], 'warning' => [__('uyarı'), 'var(--warning)', 'var(--warning-soft)'], 'info' => [__('bilgi'), 'var(--info)', 'var(--info-soft)']]; @endphp
<div class="flex flex-col gap-5">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ $tab === 'settings' ? __('E-posta ayarları') : __('Bildirimler') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ $tab === 'settings' ? __('Bildirimlerin gönderileceği SMTP sunucusu ve hangi olayların e-postayla geleceği.') : __('Süresi dolan hesaplar, dolan diskler, çöken servisler ve güvenlik güncellemeleri. Sunucu 10 dakikada bir taranır.') }}</p>
        </div>
        @if ($tab === 'settings')
            <a href="{{ route('notifications.templates') }}" wire:navigate class="np-btn inline-flex items-center gap-2"><x-icon name="mail" :size="17" />{{ __('E-posta şablonları') }}</a>
        @endif
    </section>

    @if ($tab === 'list')
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex gap-1.5 rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)">
                @foreach (['all' => __('Tümü'), 'unread' => __('Okunmamış')] as $k => $l)
                    <button type="button" wire:click="$set('filter', '{{ $k }}')" class="rounded-[10px] px-3.5 py-2 text-sm font-semibold" aria-pressed="{{ $filter === $k ? 'true' : 'false' }}" style="{{ $filter === $k ? 'background:var(--surface-2);color:var(--text)' : 'color:var(--text-muted)' }}">{{ __($l) }}@if ($k === 'unread' && $unread) <span class="ml-1 font-mono text-xs">{{ $unread }}</span>@endif</button>
                @endforeach
            </div>
            <div class="flex gap-2">
                @if ($unread)<button type="button" wire:click="readAll" class="np-btn !h-10 !px-3.5 text-[13px]">{{ __('Tümünü okundu say') }}</button>@endif
                <button type="button" wire:click="clearRead" class="np-btn !h-10 !px-3.5 text-[13px]">{{ __('30 günden eskileri temizle') }}</button>
                @if ($items->count())<button type="button" wire:click="$set('confirmClear', true)" class="np-btn !h-10 !px-3.5 text-[13px]">{{ __('Tümünü temizle') }}</button>@endif
            </div>
        </div>
        <section class="np-card !p-0 overflow-hidden">
            @forelse ($items as $n)
                @php [$ll, $c, $bg] = $lv[$n->data['level'] ?? 'info'] ?? $lv['info']; @endphp
                <div class="flex items-start gap-3.5 border-b px-5 py-4" style="border-color:var(--border);{{ $n->read_at ? '' : 'background:var(--surface-2)' }}" wire:key="n-{{ $n->id }}">
                    <span class="mt-0.5 rounded-lg px-2 py-1 text-[11px] font-bold" style="background:{{ $bg }};color:{{ $c }}">{{ $ll }}</span>
                    <div class="min-w-0 flex-1">
                        <div class="{{ $n->read_at ? 'font-medium' : 'font-bold' }}">{{ \App\Services\Alerts::show($n->data, 'title') }}</div>
                        <div class="mt-0.5 text-sm np-muted">{{ \App\Services\Alerts::show($n->data, 'body') }}</div>
                        <div class="mt-1.5 flex flex-wrap gap-3 text-[12px] np-muted">
                            <span title="{{ $n->created_at->timezone(config('app.timezone'))->translatedFormat('j F Y H:i') }}">{{ $n->created_at->diffForHumans() }}</span>
                            @if (! empty($n->data['url']))<a href="{{ \App\Services\Alerts::local($n->data['url']) }}" wire:navigate wire:click="read('{{ $n->id }}')" class="font-semibold" style="color:var(--accent-text)">{{ __('Git →') }}</a>@endif
                            @unless ($n->read_at)<button type="button" wire:click="read('{{ $n->id }}')" class="font-semibold">{{ __('Okundu') }}</button>@endunless
                        </div>
                    </div>
                </div>
            @empty
                <p class="px-5 py-12 text-center text-sm np-muted">{{ $filter === 'unread' ? __('Okunmamış bildirim yok.') : __('Henüz bildirim yok. Her şey yolunda.') }}</p>
            @endforelse
        </section>
        {{ $items->links() }}
    @else
        <form wire:submit="saveMail" class="grid items-start gap-4 lg:grid-cols-2">
            <section class="np-card flex flex-col gap-4">
                <div><h2 class="text-lg font-bold">{{ __('E-posta (SMTP)') }}</h2><p class="mt-1 text-[13px] np-muted">{{ __('Bildirimler :email adresine gönderilir (Profil\'den değişir). Gmail, Yandex, Outlook ya da kendi SMTP sunucun olabilir; Gmail\'de "uygulama şifresi" kullan.', ['email' => auth()->user()->email]) }}</p></div>
                <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_110px]">
                    <div class="flex flex-col gap-2"><label for="m-host" class="text-[13px] font-semibold">{{ __('SMTP sunucusu') }}</label><input id="m-host" wire:model="mail.host" value="{{ $mail['host'] }}" class="np-input font-mono" placeholder="{{ __('smtp.gmail.com') }}" autocomplete="off">@error('mail.host')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                    <div class="flex flex-col gap-2"><label for="m-port" class="text-[13px] font-semibold">{{ __('Port') }}</label><input id="m-port" type="number" wire:model="mail.port" value="{{ $mail['port'] }}" class="np-input font-mono">@error('mail.port')<p class="text-[13px] font-semibold" style="color:var(--accent-text)">{{ $message }}</p>@enderror</div>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    @foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL (465)', 'none' => __('Şifresiz')] as $k => $l)
                        <label class="cursor-pointer rounded-xl border-2 px-2 py-2 text-center text-[13px] font-semibold" style="border-color:{{ $mail['encryption'] === $k ? 'var(--accent)' : 'var(--border)' }};background:{{ $mail['encryption'] === $k ? 'var(--accent-soft)' : 'var(--surface-2)' }}"><input type="radio" wire:model.live="mail.encryption" value="{{ $k }}" class="sr-only" @checked($mail['encryption'] === $k)>{{ __($l) }}</label>
                    @endforeach
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="flex flex-col gap-2"><label for="m-user" class="text-[13px] font-semibold">{{ __('Kullanıcı adı') }}</label><input id="m-user" wire:model="mail.username" value="{{ $mail['username'] }}" class="np-input" autocomplete="off"></div>
                    <div class="flex flex-col gap-2"><label for="m-pass" class="text-[13px] font-semibold">{{ __('Parola') }}</label><input id="m-pass" type="password" wire:model="mail.password" class="np-input" autocomplete="new-password" placeholder="{{ $hasPassword ? __('Kayıtlı — değiştirmek için yaz') : '' }}"></div>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="flex flex-col gap-2"><label for="m-from" class="text-[13px] font-semibold">{{ __('Gönderen adresi') }}</label><input id="m-from" type="email" wire:model="mail.from_address" value="{{ $mail['from_address'] }}" class="np-input" placeholder="{{ __('panel@ornek.com') }}">@error('mail.from_address')<p class="text-[13px] font-semibold" style="color:var(--accent-text)">{{ $message }}</p>@enderror</div>
                    <div class="flex flex-col gap-2"><label for="m-fname" class="text-[13px] font-semibold">{{ __('Gönderen adı') }}</label><input id="m-fname" wire:model="mail.from_name" value="{{ $mail['from_name'] }}" class="np-input"></div>
                </div>
                <p class="text-[12px] np-muted">{{ __('Parola veritabanında şifreli saklanır, bir daha gösterilmez.') }}</p>
            </section>
            <section class="np-card flex flex-col gap-3">
                <h2 class="text-lg font-bold">{{ __('Hangi olaylar e-postayla gelsin?') }}</h2>
                <p class="text-[13px] np-muted">{{ __('Hepsi panelde zil ile her zaman görünür.') }}</p>
                @foreach (\App\Services\Alerts::EVENTS as $k => [$name, $level])
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl px-3.5 py-2.5" style="background:var(--surface-2)">
                        <input type="checkbox" wire:model="mailEvents" value="{{ $k }}" class="h-[18px] w-[18px]" style="accent-color:var(--accent)" @checked(in_array($k, $mailEvents, true))>
                        <span class="flex-1 text-sm">{{ __($name) }}</span>
                        <span class="rounded-md px-1.5 py-0.5 text-[11px] font-bold" style="background:{{ $lv[$level][2] }};color:{{ $lv[$level][1] }}">{{ $lv[$level][0] }}</span>
                    </label>
                @endforeach
                <label class="mt-2 flex cursor-pointer items-start gap-3 rounded-xl p-3.5 text-sm" style="background:var(--info-soft)">
                    <input type="checkbox" wire:model="customerExpiry" class="mt-0.5 h-[18px] w-[18px] flex-none" style="accent-color:var(--accent)" @checked($customerExpiry)>
                    <span><strong>{{ __('Müşteriye de haber ver:') }}</strong> {{ __('süre bitimine 15, 7, 3, 1 gün kala ve bitiş günü, hesapta e-posta adresi kayıtlıysa müşteriye de e-posta gider.') }}</span>
                </label>
            </section>
            <div class="flex flex-wrap justify-end gap-2.5 lg:col-span-2">
                <button type="button" wire:click="testMail" class="np-btn" wire:loading.attr="disabled" wire:target="testMail"><span wire:loading.remove wire:target="testMail">{{ __('Kaydet ve deneme e-postası gönder') }}</span><span wire:loading wire:target="testMail">{{ __('Gönderiliyor…') }}</span></button>
                <button type="submit" class="np-btn np-btn-primary">{{ __('Kaydet') }}</button>
            </div>
        </form>
    @endif
    @if ($confirmClear)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[16vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('confirmClear', false)" wire:key="nc-modal">
            <div role="dialog" aria-modal="true" aria-labelledby="nc-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="nc-title" class="text-xl font-bold">{{ __('Tüm bildirimler silinsin mi?') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Okunmamışlar dahil bütün bildirimlerin kalıcı olarak silinir. Audit kayıtları etkilenmez.') }}</p>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('confirmClear', false)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="clearAll" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Tümünü sil') }}</button></div>
            </div>
        </div>
    @endif
</div>
