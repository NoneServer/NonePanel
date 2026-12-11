@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $cur = collect($ips)->firstWhere('address', $target);
    $otpField = '<div class="mt-4 flex flex-col gap-2"><label for="ip-otp" class="text-[13px] font-semibold">'.e(__('İki adımlı doğrulama kodu')).'</label>';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('IP adresleri') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{!! \App\Support\Locale::html('Sunucunun IP havuzu. :shared IP\'yi birçok hesap kullanır; :dedicated IP tek hesabındır: site yalnızca o IP\'de yayınlanır, dışarı giden bağlantıları da o IP\'den çıkar.', ['shared' => '<strong>'.e(__('Paylaşımlı')).'</strong>', 'dedicated' => '<strong>'.e(__('özel')).'</strong>']) !!}</p>
        </div>
        <button type="button" wire:click="open('add')" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled(! $interfaces)><x-icon name="plus" :size="18" />{{ __('IP ekle') }}</button>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="flex flex-col gap-3">
        @foreach ($ips as $ip)
            <article wire:key="ip-{{ $ip['address'] }}" class="np-card np-rise grid items-center gap-4 !p-5 md:grid-cols-[minmax(0,1fr)_auto]">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="break-all font-mono text-[17px] font-bold">{{ $ip['address'] }}<span class="np-muted font-normal">/{{ $ip['prefix'] }}</span></span>
                        @if ($ip['main'])<span class="np-badge np-badge-accent">{{ __('ana IP') }}</span>@endif
                        @if (! $ip['managed'])
                            <span class="np-badge np-badge-off">{{ __('havuzda değil') }}</span>
                        @else
                            <span class="np-badge {{ $ip['type'] === 'dedicated' ? 'np-badge-warn' : 'np-badge-ok' }}">{{ $ip['type'] === 'dedicated' ? __('özel') : __('paylaşımlı') }}</span>
                        @endif
                        @if ($ip['managed'] && ! $ip['present'])<span class="np-badge np-badge-accent" title="{{ __('Kayıtlı ama sunucuda tanımlı değil; ağ ayarı panel dışında değiştirilmiş olabilir') }}">{{ __('sunucuda yok') }}</span>@endif
                    </div>
                    <div class="mt-1 flex flex-wrap gap-x-3 text-[13px] np-muted">
                        <span>IPv{{ $ip['family'] }}</span><span>{{ $ip['iface'] }}</span>
                        @if (! empty($ip['note']))<span>{{ $ip['note'] }}</span>@endif
                    </div>
                    <div class="mt-2.5 flex flex-wrap gap-1.5">
                        @forelse ($ip['accounts'] as $u)
                            <span class="np-badge np-badge-off" title="{{ $u }}">{{ $domains[$u] ?? $u }}</span>
                        @empty
                            <span class="text-[13px] np-muted">{{ $ip['main'] ? __('Hesap yok.') : __('Atanmış hesap yok.') }}</span>
                        @endforelse
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 md:justify-end">
                    @if (! $ip['managed'])
                        <button type="button" wire:click="adopt('{{ $ip['address'] }}')" class="np-btn !h-10 !px-3.5 text-sm">{{ __('Havuza al') }}</button>
                    @else
                        @unless ($ip['main'])
                            <button type="button" wire:click="open('assign', '{{ $ip['address'] }}')" class="np-btn inline-flex items-center gap-2 !h-10 !px-3.5 text-sm"><x-icon name="users" :size="16" />{{ __('Hesap ata') }}</button>
                        @endunless
                        <button type="button" wire:click="open('type', '{{ $ip['address'] }}')" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--surface-2)" aria-label="{{ __('Düzenle') }}" title="{{ __('Tür ve not') }}"><x-icon name="edit" :size="17" /></button>
                        @unless ($ip['main'])
                            <button type="button" wire:click="open('remove', '{{ $ip['address'] }}')" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __(':s kaldır', ['s' => $ip['address']]) }}" title="{{ __('Kaldır') }}"><x-icon name="trash" :size="17" /></button>
                        @endunless
                    @endif
                </div>
            </article>
        @endforeach
    </section>

    @if ($modal)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[10vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="ipm-{{ $modal }}">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="ipm-title" class="np-rise w-full max-w-[520px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                @if ($modal === 'add')
                    <h2 id="ipm-title" class="text-xl font-bold">{{ __('IP ekle') }}</h2>
                    <p class="mt-1 text-sm np-muted">{{ __('Adres önce ağda kullanılıyor mu diye denetlenir. Sunucuya kalıcı eklenir, mevcut bağlantı kesilmez. Sunucuda zaten tanımlı bir adres yazarsan yalnızca havuza alınır.') }}</p>
                    <div class="mt-5 grid gap-3 sm:grid-cols-[minmax(0,1fr)_96px]">
                        <div class="flex flex-col gap-2"><label for="ip-addr" class="text-[13px] font-semibold">{{ __('IP adresi') }}</label>
                            <input id="ip-addr" wire:model.live.debounce.400ms="address" class="np-input font-mono" placeholder="203.0.113.25" autocomplete="off" spellcheck="false" autofocus></div>
                        <div class="flex flex-col gap-2"><label for="ip-prefix" class="text-[13px] font-semibold">{{ __('Önek') }}</label>
                            <input id="ip-prefix" wire:model="prefix" value="{{ $prefix }}" inputmode="numeric" class="np-input font-mono" maxlength="3"></div>
                    </div>
                    {!! $err('address') ?: $err('prefix') ?: '<p class="mt-1.5 text-[12px] np-muted">'.e(__('Önek, sağlayıcının verdiği ağın uzunluğu (ör. /24, /29, IPv6 için /64). Emin değilsen ana IP ile aynı bırak.')).'</p>' !!}
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <div class="flex flex-col gap-2"><label for="ip-if" class="text-[13px] font-semibold">{{ __('Ağ arayüzü') }}</label>
                            <select id="ip-if" wire:model="iface" class="np-input font-mono">@foreach ($interfaces as $i)<option value="{{ $i }}" @selected($iface === $i)>{{ $i }}</option>@endforeach</select>{!! $err('iface') !!}</div>
                        <div class="flex flex-col gap-2"><label for="ip-note" class="text-[13px] font-semibold">{{ __('Not') }} <span class="font-normal np-muted">{{ __('(isteğe bağlı)') }}</span></label>
                            <input id="ip-note" wire:model="note" maxlength="80" class="np-input" placeholder="{{ __('ör. mağaza sitesi') }}"></div>
                    </div>
                    @include('livewire.ips.type-picker')
                    {!! $otpField !!}
                        <input id="ip-otp" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" x-on:input="$el.value = $el.value.replace(/\D/g, '').slice(0, 6)" class="np-input font-mono text-lg tracking-[6px]">{!! $err('otp') !!}</div>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled"><span wire:loading.remove wire:target="save">{{ __('Ekle') }}</span><span wire:loading wire:target="save">{{ __('Denetleniyor…') }}</span></button></div>

                @elseif ($modal === 'type' && $cur)
                    <h2 id="ipm-title" class="text-xl font-bold font-mono">{{ $cur['address'] }}</h2>
                    @if ($cur['main'])<p class="mt-1 text-sm np-muted">{{ __('Ana IP her zaman paylaşımlıdır.') }}</p>@else @include('livewire.ips.type-picker') @endif
                    {!! $err('type') !!}
                    <div class="mt-4 flex flex-col gap-2"><label for="ip-note2" class="text-[13px] font-semibold">{{ __('Not') }}</label><input id="ip-note2" wire:model="note" value="{{ $note }}" maxlength="80" class="np-input"></div>
                    @if (count($cur['accounts']) && ! $cur['main'])<p class="mt-3 text-[13px] np-muted">{{ __('Türü değiştirirsen bu IP\'deki hesapların site ve çıkış ayarları hemen yeniden üretilir.') }}</p>@endif
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Kaydet') }}</button></div>

                @elseif ($modal === 'assign' && $cur)
                    <h2 id="ipm-title" class="text-xl font-bold">{{ __('Hesap ata ·') }} <span class="font-mono">{{ $cur['address'] }}</span></h2>
                    <p class="mt-1 text-sm np-muted">{{ $cur['type'] === 'dedicated' ? __('Özel IP: yalnızca bir hesap seçilebilir. Seçilen hesap başka IP\'deyse buraya taşınır.') : __('Seçilen hesaplar bu IP\'ye taşınır; seçimi kaldırılan hesap ana IP\'ye döner.') }}</p>
                    <div class="mt-4 flex max-h-[45vh] flex-col gap-1.5 overflow-y-auto">
                        @forelse ($domains as $u => $d)
                            @php $elsewhere = collect($ips)->first(fn ($x) => $x['address'] !== $cur['address'] && ! $x['main'] && in_array($u, $x['accounts'], true)); @endphp
                            <label class="flex cursor-pointer items-center gap-3 rounded-xl px-3.5 py-2.5" style="background:var(--surface-2)">
                                <input type="{{ $cur['type'] === 'dedicated' ? 'radio' : 'checkbox' }}" @if ($cur['type'] === 'dedicated') x-on:change="$wire.set('assignTo', ['{{ $u }}'])" name="assign1" @checked(in_array($u, $assignTo, true)) @else wire:model="assignTo" @checked(in_array($u, $assignTo, true)) @endif value="{{ $u }}" class="h-[18px] w-[18px]" style="accent-color:var(--accent)">
                                <span class="flex-1 text-sm">{{ $d }} <span class="font-mono text-[12px] np-muted">{{ $u }}</span></span>
                                @if ($elsewhere)<span class="font-mono text-[12px] np-muted">{{ __('şu an :ip', ['ip' => $elsewhere['address']]) }}</span>@endif
                            </label>
                        @empty
                            <p class="text-sm np-muted">{{ __('Henüz hesap yok.') }}</p>
                        @endforelse
                    </div>
                    @if ($cur['type'] === 'dedicated' && $assignTo)
                        <button type="button" wire:click="$set('assignTo', [])" class="mt-2 text-[13px] font-semibold underline np-muted">{{ __('Atamayı kaldır (ana IP\'ye döndür)') }}</button>
                    @endif
                    {!! $err('assignTo') !!}
                    <p class="mt-3 text-[12px] np-muted">{{ __('Not: alan adının DNS kaydı yeni IP\'yi göstermeden site o IP\'den açılmaz. DNS modülü geldiğinde kayıtlar otomatik güncellenecek.') }}</p>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Uygula') }}</button></div>

                @elseif ($modal === 'remove' && $cur)
                    <h2 id="ipm-title" class="text-xl font-bold">{{ __('IP kaldırılsın mı?') }}</h2>
                    <p class="mt-2 text-sm np-muted"><span class="font-mono font-semibold" style="color:var(--text)">{{ $cur['address'] }}</span> {{ __('havuzdan çıkarılır ve sunucudan silinir.') }}</p>
                    @if ($cur['accounts'])<p class="mt-2 text-sm font-semibold" style="color:var(--warning)">{{ __('Bu IP\'ye atanmış hesaplar var; önce onları başka IP\'ye taşı.') }}</p>@endif
                    <label class="mt-4 flex cursor-pointer items-start gap-3 rounded-xl px-3.5 py-3 text-sm" style="background:var(--surface-2)">
                        <input type="checkbox" wire:model="keepOnSystem" class="mt-0.5 h-[18px] w-[18px]" style="accent-color:var(--accent)">
                        <span>{{ __('Sunucuda bırak, yalnızca havuzdan çıkar') }}<span class="block text-[13px] np-muted">{{ __('Adres başka bir amaçla kullanılıyorsa.') }}</span></span>
                    </label>
                    {!! $otpField !!}
                        <input id="ip-otp" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" x-on:input="$el.value = $el.value.replace(/\D/g, '').slice(0, 6)" class="np-input font-mono text-lg tracking-[6px]">{!! $err('otp') !!}</div>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Kaldır') }}</button></div>
                @endif
            </form>
        </div>
    @endif
</div>
