@php
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $hosts = collect($rows)->flatMap(fn ($a) => collect($a['domains'])->map(fn ($d) => ['name' => $d['name'], 'username' => $a['username']]));
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Erişim koruması') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('Bir klasörü kullanıcı adı ve parolayla koru (ör. yönetim paneli) ve resimlerinin başka sitelerde izinsiz gösterilmesini (hotlink) engelle.') }}</p>
        </div>
        @if ($hosts->count())
            <select wire:model.live="host" class="np-input sm:!w-auto sm:min-w-[300px]" aria-label="{{ __('Alan adı') }}">
                @if ($customer)
                    @foreach ($hosts as $h)<option value="{{ $h['name'] }}">{{ $h['name'] }}</option>@endforeach
                @else
                    @foreach ($hosts->groupBy('username') as $u => $hs)<optgroup label="{{ $u }}">@foreach ($hs as $h)<option value="{{ $h['name'] }}">{{ $h['name'] }}</option>@endforeach</optgroup>@endforeach
                @endif
            </select>
        @endif
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if ($access)
        <section class="np-card np-rise flex flex-col gap-4 !p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="text-[16px] font-bold">{{ __('Klasör parola koruması') }}</h2>
                    <p class="mt-0.5 text-[13px] np-muted">{{ __('Ziyaretçi klasöre girmeden önce tarayıcı kullanıcı adı ve parola sorar. Klasördeki PHP dosyaları da korunur.') }}</p></div>
                <button type="button" wire:click="openProtect" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled(count($access['protect']) >= 10)><x-icon name="plus" :size="16" />{{ __('Klasör koru') }}</button>
            </div>
            @unless ($access['ssl'])
                <div class="flex items-center gap-2 rounded-xl p-3 text-[13px]" style="background:var(--accent-soft);color:var(--accent-text)" role="note"><x-icon name="alert" :size="16" />{{ __('Bu sitede SSL yok: parola tarayıcıdan şifrelenmeden gönderilir. Önce SSL sertifikası al.') }}</div>
            @endunless
            @forelse ($access['protect'] as $p)
                <article wire:key="p-{{ $p['path'] }}" class="flex flex-wrap items-center gap-3 rounded-2xl border p-4" style="border-color:var(--border)">
                    <span class="grid h-9 w-9 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="key" :size="16" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="font-mono text-[14px] font-semibold">{{ $host }}{{ $p['path'] === '/' ? '/' : $p['path'].'/' }}@if ($p['path'] === '/') <span class="np-badge font-sans" style="background:var(--surface-2)">{{ __('tüm site') }}</span>@endif</div>
                        <div class="mt-0.5 text-[12px] np-muted">{{ $p['realm'] }} · {{ trans_choice(':n kullanıcı|:n kullanıcı', count($p['users']), ['n' => count($p['users'])]) }}: {{ implode(', ', $p['users']) }}</div>
                    </div>
                    <button type="button" wire:click="openProtect('{{ $p['path'] }}')" class="np-btn !px-2.5 !py-2" aria-label="{{ __('Düzenle') }}"><x-icon name="edit" :size="15" /></button>
                    <button type="button" wire:click="askRemove('{{ $p['path'] }}')" class="np-btn !px-2.5 !py-2" aria-label="{{ __('Korumayı kaldır') }}"><x-icon name="trash" :size="15" /></button>
                </article>
            @empty
                <p class="text-sm np-muted">{{ __('Korunan klasör yok.') }}</p>
            @endforelse
        </section>

        <form wire:submit="saveHotlink" class="np-card np-rise flex flex-col gap-4 !p-6">
            <div><h2 class="text-[16px] font-bold">{{ __('Hotlink koruması') }}</h2>
                <p class="mt-0.5 text-[13px] np-muted">{{ __('Başka siteler resimlerini, videolarını ve PDF dosyalarını kendi sayfalarında gösteremez (bant genişliğin onlara harcanmaz). Doğrudan açılış ve kendi sitelerin her zaman serbest.') }}</p></div>
            <label class="flex items-center gap-2.5 text-sm font-semibold"><input type="checkbox" wire:model.live="hlEnabled">{{ __('Hotlink korumasını aç') }}</label>
            @if ($hlEnabled)
                <label class="flex items-start gap-2.5 text-sm"><input type="checkbox" wire:model="hlSearch" class="mt-1"><span>{{ __('Arama motorları ve sosyal ağlar gösterebilsin') }}<br><span class="text-[12px] np-muted">{{ __('Google, Bing, Yandex görsel arama; Facebook, X, LinkedIn, Pinterest önizlemeleri.') }}</span></span></label>
                <div class="flex flex-col gap-1.5"><label for="h-a" class="text-[13px] font-semibold">{{ __('Ayrıca izin verilen siteler') }}</label>
                    <textarea id="h-a" wire:model="hlAllow" rows="3" class="np-input font-mono text-[13px]" placeholder="ortak-site.com&#10;*.cdn-ornek.com" spellcheck="false"></textarea>
                    <span class="text-[12px] np-muted">{{ __('Her satıra bir alan adı. Hesabındaki tüm alan adları ve alt alan adları kendiliğinden izinli.') }}</span></div>
            @endif
            <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="saveHotlink">{{ __('Kaydet') }}</button></div>
        </form>
    @elseif (! $error)
        <p class="text-sm np-muted">{{ __('Henüz alan adı yok.') }}</p>
    @endif

    @if ($modal === 'protect')
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[6vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-p">
            <form wire:submit="saveProtect" role="dialog" aria-modal="true" aria-labelledby="pr-title" class="np-rise w-full max-w-[620px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="pr-title" class="text-xl font-bold">{{ $pEdit ? __('Korumayı düzenle') : __('Klasör koru') }}</h2>
                <div class="mt-5 flex flex-col gap-4">
                    <div class="flex flex-col gap-1.5"><label for="pr-path" class="text-[12px] font-semibold np-muted">{{ __('Klasör') }}</label>
                        <div class="flex items-center gap-1.5"><span class="font-mono text-[13px] np-muted">{{ $host }}</span><input id="pr-path" wire:model="pPath" class="np-input font-mono" placeholder="/yonetim" @readonly($pEdit) spellcheck="false"></div>
                        <span class="text-[12px] np-muted">{{ __('Sitenin kökünden yol; tüm siteyi korumak için / yaz.') }}</span></div>
                    <div class="flex flex-col gap-1.5"><label for="pr-realm" class="text-[12px] font-semibold np-muted">{{ __('Giriş penceresindeki başlık') }}</label>
                        <input id="pr-realm" wire:model="pRealm" maxlength="60" class="np-input"></div>
                    <fieldset class="flex flex-col gap-2"><legend class="mb-1 text-[12px] font-semibold np-muted">{{ __('Kullanıcılar') }}</legend>
                        @foreach ($pUsers as $i => $u)
                            <div class="flex flex-wrap items-center gap-2" wire:key="u-{{ $i }}">
                                <input wire:model="pUsers.{{ $i }}.name" class="np-input w-[150px] font-mono text-[13px]" placeholder="{{ __('kullanıcı adı') }}" aria-label="{{ __('Kullanıcı adı') }}" @readonly($u['existing']) spellcheck="false" autocomplete="off">
                                <input wire:model="pUsers.{{ $i }}.password" class="np-input min-w-0 flex-1 font-mono text-[13px]" placeholder="{{ $u['existing'] ? __('değişmeyecekse boş bırak') : __('parola') }}" aria-label="{{ __('Parola') }}" spellcheck="false" autocomplete="new-password">
                                <button type="button" wire:click="genPassword({{ $i }})" class="np-btn !px-2.5 !py-2" aria-label="{{ __('Yeni parola üret') }}"><x-icon name="refresh" :size="15" /></button>
                                <button type="button" wire:click="removeUser({{ $i }})" class="np-btn !px-2.5 !py-2" aria-label="{{ __('Kullanıcıyı çıkar') }}" @disabled(count($pUsers) <= 1)><x-icon name="x" :size="15" /></button>
                            </div>
                        @endforeach
                        <button type="button" wire:click="addUser" class="self-start text-[13px] underline np-muted" @disabled(count($pUsers) >= 20)>{{ __('Kullanıcı ekle') }}</button>
                        <span class="text-[12px] np-muted">{{ \App\Support\PasswordPolicy::describe('customer') }} {{ __('Panel parolayı saklamaz; kaydetmeden önce not al.') }}</span>
                    </fieldset>
                    {!! $err('modal') !!}
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="saveProtect">{{ __('Kaydet') }}</button>
                </div>
            </form>
        </div>
    @elseif ($modal === 'remove')
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-r">
            <div role="dialog" aria-modal="true" aria-labelledby="rm-title" class="np-rise w-full max-w-[440px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="rm-title" class="text-xl font-bold">{{ __('Korumayı kaldır') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __(':p klasörü herkese açık olur. Dosyalar silinmez.', ['p' => $host.($pPath === '/' ? '/' : $pPath.'/')]) }}</p>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="doRemove" class="np-btn np-btn-primary">{{ __('Kaldır') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
