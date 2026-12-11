@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Yönlendirmeler') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('Bir alan adının tamamını başka bir adrese taşı ya da tek bir sayfayı yeni adresine yönlendir. 301 kalıcıdır (arama motorları yeni adresi kaydeder), 302 geçicidir.') }}</p>
        </div>
        <button type="button" wire:click="open('add')" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled($accounts->isEmpty())><x-icon name="plus" :size="18" />{{ __('Yönlendirme ekle') }}</button>
    </section>

    <section class="flex flex-wrap gap-3">
        @unless (\App\Support\Panel::isUser())
        <select wire:model.live="account" class="np-input sm:!w-auto sm:min-w-[220px]" aria-label="{{ __('Hesap') }}">
            <option value="">{{ __('Tüm hesaplar') }}</option>
            @foreach ($accounts as $a)<option value="{{ $a->username }}" @selected($account === $a->username)>{{ $a->domain }} ({{ $a->username }})</option>@endforeach
        </select>
        @endunless
        <select wire:model.live="host" class="np-input sm:!w-auto sm:min-w-[220px]" aria-label="{{ __('Alan adı') }}">
            <option value="">{{ __('Tüm alan adları') }}</option>
            @foreach ($allHosts as $h)<option value="{{ $h }}" @selected($host === $h)>{{ $h }}</option>@endforeach
        </select>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="flex flex-col gap-3">
        @forelse ($list as $r)
            <article wire:key="rd-{{ $r['id'] }}" class="np-card np-rise grid items-center gap-4 !p-5 md:grid-cols-[minmax(0,1fr)_auto]">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2 font-mono text-[14px]">
                        <span class="font-bold">{{ $r['host'] }}{{ $r['path'] === '/' ? '' : $r['path'] }}</span>
                        <span class="np-muted">→</span>
                        <span class="break-all">{{ $r['to'] }}{{ $r['keep_path'] ? '…' : '' }}</span>
                    </div>
                    <div class="mt-1.5 flex flex-wrap gap-2 text-[13px] np-muted">
                        <span class="np-badge {{ $r['code'] === 301 ? 'np-badge-ok' : 'np-badge-warn' }}">{{ $r['code'] }} · {{ $r['code'] === 301 ? __('kalıcı') : __('geçici') }}</span>
                        <span>{{ $r['path'] === '/' ? ($r['keep_path'] ? __('Tüm site, adres yolu korunur') : __('Tüm site, hedefin kendisine')) : __('Yalnızca bu adres') }}</span>
                        @unless (\App\Support\Panel::isUser())<span>{{ $accounts[$r['username']]->domain ?? $r['username'] }} ({{ $r['username'] }})</span>@endunless
                    </div>
                </div>
                <div class="flex justify-end"><button type="button" wire:click="open('delete', '{{ $r['id'] }}')" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __(':s kaldır', ['s' => $r['host'].$r['path']]) }}" title="{{ __('Kaldır') }}"><x-icon name="trash" :size="17" /></button></div>
            </article>
        @empty
            <div class="np-card flex flex-col items-center gap-2 py-12 text-center">
                <span class="np-muted"><x-icon name="globe" :size="32" /></span>
                <h2 class="text-lg font-bold">{{ __('Henüz yönlendirme yok') }}</h2>
                <p class="text-sm np-muted">{{ __('Örneğin eski alan adını yenisine taşımak ya da silinen bir sayfayı yeni adresine göndermek için.') }}</p>
            </div>
        @endforelse
    </section>

    @if ($modal)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[10vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="rdm-{{ $modal }}">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="rdm-title" class="np-rise w-full max-w-[560px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                @if ($modal === 'add')
                    <h2 id="rdm-title" class="text-xl font-bold">{{ __('Yönlendirme ekle') }}</h2>
                    <div class="mt-5 flex flex-col gap-4">
                        <div class="grid gap-3 {{ \App\Support\Panel::isUser() ? '' : 'sm:grid-cols-2' }}">
                            @unless (\App\Support\Panel::isUser())
                            <div class="flex flex-col gap-2"><label for="rd-acc" class="text-[13px] font-semibold">{{ __('Hesap') }}</label>
                                <select id="rd-acc" wire:model.live="mAccount" class="np-input">@foreach ($accounts as $a)<option value="{{ $a->username }}" @selected($mAccount === $a->username)>{{ $a->domain }} ({{ $a->username }})</option>@endforeach</select></div>
                            @endunless
                            <div class="flex flex-col gap-2"><label for="rd-host" class="text-[13px] font-semibold">{{ __('Alan adı') }}</label>
                                <select id="rd-host" wire:model="mHost" class="np-input">@foreach ($hostOptions as $h)<option value="{{ $h }}" @selected($mHost === $h)>{{ $h }}</option>@endforeach</select>{!! $err('mHost') !!}</div>
                        </div>
                        <fieldset class="flex flex-col gap-2">
                            <legend class="mb-2 text-[13px] font-semibold">{{ __('Ne yönlendirilsin?') }}</legend>
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach (['site' => [__('Tüm site'), __('Alan adına gelen her istek')], 'path' => [__('Tek bir adres'), __('Ör. /eski-sayfa')]] as $k => [$t, $h])
                                    <label class="cursor-pointer rounded-xl border-2 px-3.5 py-2.5" style="border-color:{{ $mScope === $k ? 'var(--accent)' : 'var(--border)' }};background:{{ $mScope === $k ? 'var(--accent-soft)' : 'var(--surface-2)' }}">
                                        <input type="radio" wire:model.live="mScope" value="{{ $k }}" class="sr-only" @checked($mScope === $k)><span class="block text-sm font-semibold">{{ $t }}</span><span class="block text-[12px] np-muted">{{ $h }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        @if ($mScope === 'path')
                            <div class="flex flex-col gap-2"><label for="rd-path" class="text-[13px] font-semibold">{{ __('Yol') }}</label>
                                <input id="rd-path" wire:model="mPath" class="np-input font-mono" placeholder="{{ __('/eski-sayfa') }}" autocomplete="off" spellcheck="false">{!! $err('mPath') !!}</div>
                        @endif
                        <div class="flex flex-col gap-2"><label for="rd-to" class="text-[13px] font-semibold">{{ __('Hedef') }}</label>
                            <input id="rd-to" wire:model="mTo" class="np-input font-mono" placeholder="{{ $mScope === 'site' ? __('https://yeni-adres.com') : __('/yeni-sayfa ya da https://…') }}" autocomplete="off" spellcheck="false">{!! $err('mTo') !!}</div>
                        @if ($mScope === 'site')
                            <label class="flex cursor-pointer items-start gap-2.5 text-sm"><input type="checkbox" wire:model="mKeepPath" class="mt-0.5 h-[18px] w-[18px]" style="accent-color:var(--accent)" @checked($mKeepPath)>
                                <span>{{ __('Adres yolunu koru') }}<span class="block text-[13px] np-muted">{{ __('eski.com/hakkimizda → yeni.com/hakkimizda. Kapalıysa her istek hedefin kendisine gider.') }}</span></span></label>
                        @endif
                        <div class="flex flex-col gap-2"><span class="text-[13px] font-semibold">{{ __('Tür') }}</span>
                            <div class="flex flex-wrap gap-4 text-sm">
                                <label class="flex cursor-pointer items-center gap-2"><input type="radio" wire:model="mCode" value="301" style="accent-color:var(--accent)" @checked($mCode === 301)> {{ __('301 · kalıcı') }}</label>
                                <label class="flex cursor-pointer items-center gap-2"><input type="radio" wire:model="mCode" value="302" style="accent-color:var(--accent)" @checked($mCode === 302)> {{ __('302 · geçici') }}</label>
                            </div>
                        </div>
                    </div>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('Ekle') }}</button></div>
                @else
                    <h2 id="rdm-title" class="text-xl font-bold">{{ __('Yönlendirme kaldırılsın mı?') }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Adres yeniden sitenin kendi içeriğini gösterir.') }}</p>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Kaldır') }}</button></div>
                @endif
            </form>
        </div>
    @endif
</div>
