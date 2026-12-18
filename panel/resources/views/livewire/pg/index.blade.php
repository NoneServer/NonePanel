@php
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $dbs = $data['databases'] ?? [];
    $users = $data['users'] ?? [];
    $lvl = ['all' => __('Tam yetki'), 'readonly' => __('Salt okuma')];
    $dsn = fn ($u, $d) => 'postgresql://'.$u.':PAROLA@127.0.0.1:'.($data['port'] ?? 5432).'/'.$d;
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('PostgreSQL') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Hesabın PostgreSQL veritabanları ve kullanıcıları. Sunucu yalnızca bu sunucudaki sitelere ve uygulamalara açıktır (127.0.0.1); her hesap yalnızca kendi veritabanlarını görür. Veritabanları yedeklemeye dahildir.') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if (! $customer && count($accounts) > 1)
                <select wire:model.live="account" class="np-input sm:!w-auto sm:min-w-[220px]" aria-label="{{ __('Hesap') }}">
                    @foreach ($accounts as $u)<option value="{{ $u }}">{{ $u }}</option>@endforeach
                </select>
            @endif
            @if ($data && $data['installed'])
                <button type="button" wire:click="openUser" class="np-btn inline-flex items-center gap-2"><x-icon name="users" :size="16" />{{ __('Yeni kullanıcı') }}</button>
                <button type="button" wire:click="openCreate" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="plus" :size="16" />{{ __('Yeni veritabanı') }}</button>
            @endif
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if ($data && ! $data['installed'])
        <section class="np-card np-rise flex flex-col items-start gap-3 !p-7">
            <h2 class="text-[17px] font-bold">{{ __('PostgreSQL bu sunucuda kurulu değil') }}</h2>
            @if ($customer)
                <p class="text-[14px] np-muted">{{ __('PostgreSQL veritabanı kullanmak için hizmet sağlayıcınla görüş.') }}</p>
            @else
                <p class="text-[14px] np-muted">{{ __('Servisler → Bileşenler\'den PostgreSQL\'i kur; NoneCore güvenli ayarlarla (yalnızca 127.0.0.1, SCRAM parolalar) yapılandırır.') }}</p>
                <a href="{{ route('services.components') }}" wire:navigate class="np-btn np-btn-primary">{{ __('Bileşenlere git') }}</a>
            @endif
        </section>
    @elseif ($data)
        <section class="np-card np-rise flex flex-col gap-4 !p-6">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-[17px] font-bold">{{ __('Veritabanları') }}</h2>
                <span class="text-[13px] np-muted">PostgreSQL {{ $data['version'] ?? '' }}</span>
            </div>
            @forelse ($dbs as $d)
                <div wire:key="pgdb-{{ $d['name'] }}" class="flex flex-wrap items-center gap-3 border-t pt-4" style="border-color:var(--border)">
                    <span class="grid h-10 w-10 place-items-center rounded-2xl" style="background:var(--surface-2)"><x-icon name="db" :size="18" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="font-mono text-[15px] font-semibold">{{ $d['name'] }}</div>
                        <div class="mt-0.5 flex flex-wrap gap-x-3 text-[13px] np-muted">
                            <span>{{ $d['size_mb'] }} MB</span>
                            @forelse ($d['users'] as $u => $l)
                                <span><span class="font-mono">{{ $u }}</span> · {{ $lvl[$l] ?? $l }}</span>
                            @empty
                                <span>{{ __('Henüz kullanıcı yetkisi yok') }}</span>
                            @endforelse
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" wire:click="openGrant('{{ $d['name'] }}')" class="np-btn !py-1.5 text-[13px]" @disabled(! count($users))>{{ \App\Support\Locale::c('Yetkiler', 'db') }}</button>
                        <button type="button" wire:click="askDeleteDb('{{ $d['name'] }}')" class="np-btn !px-2.5 !py-1.5" aria-label="{{ __('Sil') }}"><x-icon name="trash" :size="15" /></button>
                    </div>
                </div>
            @empty
                <p class="text-[14px] np-muted">{{ __('Henüz PostgreSQL veritabanı yok. "Yeni veritabanı" ile aynı adda bir kullanıcıyla birlikte oluşturabilirsin.') }}</p>
            @endforelse
        </section>

        <section class="np-card np-rise flex flex-col gap-4 !p-6">
            <h2 class="text-[17px] font-bold">{{ __('Kullanıcılar') }}</h2>
            @forelse ($users as $u)
                <div wire:key="pgu-{{ $u['name'] }}" class="flex flex-wrap items-center gap-3 border-t pt-4" style="border-color:var(--border)">
                    <span class="grid h-10 w-10 place-items-center rounded-2xl" style="background:var(--surface-2)"><x-icon name="users" :size="18" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2"><span class="font-mono text-[15px] font-semibold">{{ $u['name'] }}</span>
                            @if (! $u['login'])<span class="np-badge" style="background:var(--warning-soft);color:var(--warning)">{{ __('Giriş kapalı') }}</span>@endif</div>
                        <div class="mt-0.5 text-[13px] np-muted">
                            @php $on = collect($dbs)->filter(fn ($d) => isset($d['users'][$u['name']]))->map(fn ($d) => $d['name'].' ('.($lvl[$d['users'][$u['name']]] ?? '').')')->implode(', '); @endphp
                            {{ $on !== '' ? $on : __('Hiçbir veritabanında yetkisi yok') }}
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" wire:click="askPassword('{{ $u['name'] }}')" class="np-btn !py-1.5 text-[13px]">{{ __('Parola değiştir') }}</button>
                        <button type="button" wire:click="askDeleteUser('{{ $u['name'] }}')" class="np-btn !px-2.5 !py-1.5" aria-label="{{ __('Sil') }}"><x-icon name="trash" :size="15" /></button>
                    </div>
                </div>
            @empty
                <p class="text-[14px] np-muted">{{ __('Henüz kullanıcı yok.') }}</p>
            @endforelse
        </section>

        <section class="np-card np-rise flex flex-col gap-3 !p-6">
            <h2 class="text-[17px] font-bold">{{ __('Bağlantı bilgileri') }}</h2>
            <div class="grid gap-2 text-[14px] sm:grid-cols-[160px_1fr]">
                <span class="np-muted">{{ __('Sunucu') }}</span><span class="font-mono">127.0.0.1</span>
                <span class="np-muted">{{ __('Port') }}</span><span class="font-mono">{{ $data['port'] ?? 5432 }}</span>
                <span class="np-muted">{{ __('Örnek adres') }}</span><span class="break-all font-mono text-[13px]">{{ $dsn(($users[0]['name'] ?? $this->prefix().'kullanici'), ($dbs[0]['name'] ?? $this->prefix().'veritabani')) }}</span>
            </div>
            <ul class="list-disc pl-5 text-[13px] leading-6 np-muted">
                <li>{{ __('Tam yetkili kullanıcılar tabloları ortak sahiplikle oluşturur: aynı veritabanındaki diğer tam yetkili kullanıcı da değiştirebilir. Salt okuma kullanıcısı yalnızca okur (sonradan oluşturulan tablolar dahil).') }}</li>
                <li>{{ __('Güvenilir eklentiler (pgcrypto, uuid-ossp, hstore, citext…) tam yetkili kullanıcıyla CREATE EXTENSION ile açılabilir.') }}</li>
                <li>{{ __('Uzaktan (sunucu dışından) bağlantı kapalıdır; gerekirse SSH tüneli kullan.') }}</li>
                @unless ($customer)<li>{{ __('PHP sitelerinin bağlanması için PHP → Eklentiler\'den pgsql eklentisini kur.') }} <a href="{{ route('php.extensions') }}" wire:navigate class="underline">{{ __('Eklentilere git') }}</a></li>@endunless
            </ul>
        </section>
    @endif

    @if (in_array($modal, ['create', 'user', 'password'], true))
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[8vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-{{ $modal }}">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="pm-title" class="np-rise w-full max-w-[520px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="pm-title" class="text-xl font-bold">{{ match ($modal) { 'create' => __('Yeni PostgreSQL veritabanı'), 'user' => __('Yeni PostgreSQL kullanıcısı'), default => __(':n parolası', ['n' => $target]) } }}</h2>
                <div class="mt-5 flex flex-col gap-4">
                    @if ($modal !== 'password')
                        <div class="flex flex-col gap-1.5"><label for="pm-n" class="text-[12px] font-semibold np-muted">{{ __('Ad') }}</label>
                            <div class="flex items-center gap-1"><span class="font-mono np-muted">{{ $this->prefix() }}</span><input id="pm-n" wire:model="mName" class="np-input font-mono" maxlength="40" spellcheck="false" autocomplete="off" autofocus></div>
                            {!! $err('mName') !!}</div>
                    @endif
                    @if ($modal === 'create')
                        <label class="flex items-start gap-2.5 text-sm"><input type="checkbox" wire:model="withUser" class="mt-1"><span>{{ __('Aynı adda tam yetkili bir kullanıcı da oluştur') }}<br><span class="text-[12px] np-muted">{{ __('Parola otomatik üretilir ve bir kez gösterilir.') }}</span></span></label>
                    @else
                        <div class="flex flex-col gap-1.5"><label for="pm-p" class="text-[12px] font-semibold np-muted">{{ __('Parola') }}</label>
                            <div class="flex gap-2"><input id="pm-p" wire:model="mPass" class="np-input font-mono" spellcheck="false" autocomplete="new-password">
                                <button type="button" wire:click="generate" class="np-btn !px-3" aria-label="{{ __('Yeni parola üret') }}" title="{{ __('Yeni parola üret') }}"><x-icon name="refresh" :size="15" /></button></div>
                            {!! $err('mPass') !!}</div>
                    @endif
                    @if ($modal === 'user' && count($dbs))
                        <div class="flex flex-col gap-1.5"><label for="pm-d" class="text-[12px] font-semibold np-muted">{{ __('Tam yetki verilecek veritabanı (isteğe bağlı)') }}</label>
                            <select id="pm-d" wire:model="mDb" class="np-input"><option value="">{{ __('— şimdilik yok —') }}</option>@foreach ($dbs as $d)<option value="{{ $d['name'] }}">{{ $d['name'] }}</option>@endforeach</select></div>
                    @endif
                    {!! $err('modal') !!}
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $modal === 'password' ? __('Kaydet') : __('Oluştur') }}</button>
                </div>
            </form>
        </div>
    @elseif ($modal === 'grant')
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[8vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-g">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="pg-title" class="np-rise w-full max-w-[560px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="pg-title" class="text-xl font-bold">{{ __(':n · yetkiler', ['n' => $target]) }}</h2>
                <div class="mt-5 flex flex-col gap-3">
                    @foreach ($levels as $u => $l)
                        <div wire:key="lv-{{ $u }}" class="flex flex-wrap items-center gap-3">
                            <label for="lv-{{ $loop->index }}" class="min-w-0 flex-1 font-mono text-[14px]">{{ $u }}</label>
                            <select id="lv-{{ $loop->index }}" wire:model="levels.{{ $u }}" class="np-input sm:!w-[180px]">
                                <option value="none">{{ __('Erişim yok') }}</option>
                                <option value="readonly">{{ __('Salt okuma') }}</option>
                                <option value="all">{{ __('Tam yetki') }}</option>
                            </select>
                        </div>
                    @endforeach
                    {!! $err('modal') !!}
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('Kaydet') }}</button>
                </div>
            </form>
        </div>
    @elseif (in_array($modal, ['deleteDb', 'deleteUser'], true))
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-{{ $modal }}">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="pd-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="pd-title" class="text-xl font-bold">{{ __(':n silinsin mi?', ['n' => $target]) }}</h2>
                @if ($modal === 'deleteDb')
                    <p class="mt-2 text-sm np-muted">{{ __('Silmeden önce bir döküm alınır ve karantinada saklanır. Kullanıcılar silinmez, yalnızca bu veritabanındaki yetkileri kalkar.') }}</p>
                    <label for="pd-c" class="mt-4 block text-[12px] font-semibold np-muted">{{ __('Onay için tam adı yaz') }}</label>
                    <input id="pd-c" wire:model="confirm" class="np-input mt-1.5 font-mono" spellcheck="false" autocomplete="off" placeholder="{{ $target }}">
                    {!! $err('confirm') !!}
                @else
                    <p class="mt-2 text-sm np-muted">{{ __('Bu kullanıcıyla açık bağlantılar kesilir; kullanıcıyı kullanan siteler veritabanına bağlanamaz.') }}</p>
                @endif
                <div class="mt-2">{!! $err('modal') !!}</div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('Sil') }}</button>
                </div>
            </form>
        </div>
    @elseif ($modal === 'credentials' && $credentials)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[10vh]" style="background:var(--scrim)" wire:key="m-c">
            <div role="dialog" aria-modal="true" aria-labelledby="pc-title" class="np-rise w-full max-w-[560px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="pc-title" class="text-xl font-bold">{{ __('Bağlantı bilgileri') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Parola yalnızca şimdi gösteriliyor; kaydet. Unutursan "Parola değiştir" ile yenisini belirlersin.') }}</p>
                <div class="mt-4 grid gap-2 rounded-2xl p-4 text-[14px] sm:grid-cols-[120px_1fr]" style="background:var(--surface-2)">
                    @if ($credentials['db'])<span class="np-muted">{{ __('Veritabanı') }}</span><span class="font-mono">{{ $credentials['db'] }}</span>@endif
                    <span class="np-muted">{{ __('Kullanıcı') }}</span><span class="font-mono">{{ $credentials['user'] }}</span>
                    <span class="np-muted">{{ __('Parola') }}</span>
                    <span class="flex items-center gap-2"><span class="min-w-0 flex-1 break-all font-mono">{{ $credentials['password'] }}</span>
                        <button type="button" class="np-btn !py-1 text-[12px]" data-v="{{ $credentials['password'] }}" x-data x-on:click="$copy($el.dataset.v)">{{ __('Kopyala') }}</button></span>
                    <span class="np-muted">{{ __('Sunucu') }}</span><span class="font-mono">127.0.0.1:{{ $data['port'] ?? 5432 }}</span>
                </div>
                <div class="mt-6 flex justify-end"><button type="button" wire:click="$set('modal', null)" class="np-btn np-btn-primary">{{ __('Tamam') }}</button></div>
            </div>
        </div>
    @endif
</div>
