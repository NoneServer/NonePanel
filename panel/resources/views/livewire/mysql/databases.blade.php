@php
    $users = $tab === 'users';
    $levels = ['all' => __('Tam yetki'), 'readonly' => __('Salt okunur'), 'custom' => \App\Support\Locale::c('Özel', 'yetki')];
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $modalShell = 'fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[10vh]';
    $modalBox = 'np-rise w-full '.($modal === 'grant' ? 'max-w-[680px]' : 'max-w-[520px]').' rounded-3xl border p-7';
    $modalStyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ $users ? __('Veritabanı kullanıcıları') : __('Veritabanları') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ $users ? __('Kullanıcılar yalnızca kendi hesabının veritabanlarına bağlanabilir.') : __('Her veritabanının adı hesabın kullanıcı adıyla başlar (ör. alpha_wordpress).') }}</p>
        </div>
        <button type="button" wire:click="open('{{ $users ? 'user' : 'create' }}')" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled($accounts->isEmpty())>
            <x-icon name="plus" :size="18" />{{ $users ? __('Yeni kullanıcı') : __('Yeni veritabanı') }}
        </button>
    </section>

    <section class="flex flex-wrap gap-3">
        <select wire:model.live="account" class="np-input sm:!w-auto sm:min-w-[220px]" aria-label="{{ __('Hesap') }}">
            <option value="">{{ __('Tüm hesaplar') }}</option>
            @foreach ($accounts as $a)<option value="{{ $a->username }}" @selected($account === $a->username)>{{ $a->domain }} ({{ $a->username }})</option>@endforeach
        </select>
        <div class="relative min-w-[200px] flex-1">
            <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="17" /></span>
            <input wire:model.live.debounce.250ms="q" value="{{ $q }}" class="np-input !pl-11" placeholder="{{ __('Ada göre ara') }}" aria-label="{{ __('Ara') }}">
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="flex flex-col gap-3">
        @if (! $users)
            @forelse ($listDbs as $d)
                <article wire:key="db-{{ $d['name'] }}" class="np-card np-rise grid items-center gap-4 !p-5 md:grid-cols-[minmax(0,1fr)_auto]">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono font-bold">{{ $d['name'] }}</span>
                            @unless ($d['account'])<span class="np-badge np-badge-warn" title="{{ __('Adı hiçbir hesapla eşleşmiyor') }}">{{ __('sahipsiz') }}</span>@endunless
                        </div>
                        <div class="mt-1 flex flex-wrap gap-x-3 text-[13px] np-muted">
                            @if ($d['account'])<span>{{ $accounts[$d['account']]->domain ?? $d['account'] }}</span>@endif
                            <span>{{ \App\Support\Locale::num($d['size_mb'], 1) }} MB</span>
                            <span>{{ __(':n tablo', ['n' => $d['tables']]) }}</span>
                        </div>
                        <div class="mt-2.5 flex flex-wrap gap-1.5">
                            @forelse ($d['users'] as $u)
                                <button type="button" wire:click="open('grant', '{{ $d['name'] }}', '{{ $u['user'] }}')" class="np-badge {{ $u['level'] === 'all' ? 'np-badge-ok' : 'np-badge-off' }} font-mono" title="{{ implode(', ', $u['privileges']) }} — {{ __('değiştirmek için tıkla') }}">{{ $u['user'] }} · {{ $levels[$u['level']] }}{{ $u['level'] === 'custom' ? ' ('.count($u['privileges']).')' : '' }}</button>
                            @empty
                                <span class="text-[13px] np-muted">{{ __('Bu veritabanına bağlanabilen kullanıcı yok.') }}</span>
                            @endforelse
                        </div>
                    </div>
                    @if ($d['account'])
                        <div class="flex items-center gap-2 md:justify-end">
                            <button type="button" wire:click="open('grant', '{{ $d['name'] }}')" class="np-btn inline-flex items-center gap-2 !h-10 !px-3.5 text-sm"><x-icon name="key" :size="16" />{{ __('Kullanıcı bağla') }}</button>
                            <button type="button" wire:click="open('deleteDb', '{{ $d['name'] }}')" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __(':u sil', ['u' => $d['name']]) }}" title="{{ __('Sil') }}"><x-icon name="trash" :size="17" /></button>
                        </div>
                    @endif
                </article>
            @empty
                <div class="np-card flex flex-col items-center gap-3 py-12 text-center">
                    <div class="grid h-14 w-14 place-items-center rounded-2xl" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="db" :size="26" /></div>
                    <h2 class="text-lg font-bold">{{ $q ? __('Eşleşen veritabanı yok') : __('Henüz veritabanı yok') }}</h2>
                    @unless ($q)<p class="max-w-sm text-sm np-muted">{{ __('Bir hesap için veritabanı oluşturduğunda bağlantı bilgileri bir kez gösterilir.') }}</p>@endunless
                </div>
            @endforelse
        @else
            @forelse ($listUsers as $u)
                <article wire:key="dbu-{{ $u['user'] }}" class="np-card np-rise grid items-center gap-4 !p-5 md:grid-cols-[minmax(0,1fr)_auto]">
                    <div class="min-w-0">
                        <span class="font-mono font-bold">{{ $u['user'] }}</span>
                        <div class="mt-1 flex flex-wrap gap-x-3 text-[13px] np-muted">
                            <span>{{ $accounts[$u['account']]->domain ?? $u['account'] }}</span>
                            <span>{{ __('bağlantı') }}: {{ implode(', ', $u['hosts']) }}</span>
                        </div>
                        <div class="mt-2.5 flex flex-wrap gap-1.5">
                            @forelse ($u['dbs'] as $db)
                                <button type="button" wire:click="open('grant', '{{ $db }}', '{{ $u['user'] }}')" class="np-badge np-badge-off font-mono" title="{{ __('Yetkiyi değiştir') }}">{{ $db }}</button>
                            @empty
                                <span class="text-[13px] np-muted">{{ __('Hiçbir veritabanına yetkisi yok.') }}</span>
                            @endforelse
                        </div>
                    </div>
                    <div class="flex items-center gap-2 md:justify-end">
                        <button type="button" wire:click="open('grant', '', '{{ $u['user'] }}')" class="np-btn inline-flex items-center gap-2 !h-10 !px-3.5 text-sm"><x-icon name="db" :size="16" />{{ __('Yetki ver') }}</button>
                        <button type="button" wire:click="open('password', '{{ $u['user'] }}')" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--surface-2)" aria-label="{{ __('Yeni parola') }}" title="{{ __('Yeni parola oluştur') }}"><x-icon name="key" :size="17" /></button>
                        <button type="button" wire:click="open('deleteUser', '{{ $u['user'] }}')" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __(':u sil', ['u' => $u['user']]) }}" title="{{ __('Sil') }}"><x-icon name="trash" :size="17" /></button>
                    </div>
                </article>
            @empty
                <div class="np-card flex flex-col items-center gap-3 py-12 text-center">
                    <div class="grid h-14 w-14 place-items-center rounded-2xl" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="users" :size="26" /></div>
                    <h2 class="text-lg font-bold">{{ $q ? __('Eşleşen kullanıcı yok') : __('Henüz veritabanı kullanıcısı yok') }}</h2>
                </div>
            @endforelse
        @endif
    </section>

    @if ($modal)
        <div class="{{ $modalShell }}" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="dbm-{{ $modal }}">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="dbm-title" class="{{ $modalBox }}" style="{{ $modalStyle }}" x-trap.noscroll="true">
                @if (in_array($modal, ['create', 'user'], true))
                    @php $field = $modal === 'create' ? 'mName' : 'mUser'; @endphp
                    <h2 id="dbm-title" class="text-xl font-bold">{{ $modal === 'create' ? __('Yeni veritabanı') : __('Yeni kullanıcı') }}</h2>
                    <div class="mt-5 flex flex-col gap-2">
                        <label for="dbm-acc" class="text-[13px] font-semibold">{{ __('Hesap') }}</label>
                        <select id="dbm-acc" wire:model.live="mAccount" class="np-input">
                            @foreach ($accounts as $a)<option value="{{ $a->username }}" @selected($mAccount === $a->username)>{{ $a->domain }} ({{ $a->username }})</option>@endforeach
                        </select>
                        {!! $err('mAccount') !!}
                    </div>
                    <div class="mt-3 flex flex-col gap-2">
                        <label for="dbm-name" class="text-[13px] font-semibold">{{ $modal === 'create' ? __('Veritabanı adı') : __('Kullanıcı adı') }}</label>
                        <div class="flex items-stretch overflow-hidden rounded-[var(--radius-lg)] border" style="border-color:var(--border);background:var(--surface-2)">
                            <span class="flex items-center border-r px-3.5 font-mono text-[15px] np-muted" style="border-color:var(--border)">{{ $mAccount }}_</span>
                            <input id="dbm-name" wire:model="{{ $field }}" class="np-input !rounded-none !border-0 font-mono" maxlength="32" placeholder="wordpress" autocomplete="off" spellcheck="false" x-on:input="$el.value = $el.value.toLowerCase().replace(/[^a-z0-9_]/g, '')" autofocus>
                        </div>
                        {!! $err($field) ?: '<p class="text-[12px] np-muted">'.e(__('Küçük harf, rakam ve alt çizgi.')).'</p>' !!}
                    </div>
                    @if ($modal === 'create')
                        <label class="mt-4 flex items-start gap-3 rounded-xl px-3.5 py-3" style="background:var(--surface-2)">
                            <input type="checkbox" wire:model="withUser" class="mt-0.5 h-4 w-4" @checked($withUser)>
                            <span class="text-sm"><span class="font-semibold">{{ __('Aynı adla kullanıcı oluştur ve tam yetki ver') }}</span><span class="block text-[13px] np-muted">{{ __('WordPress gibi tek uygulamalar için önerilir. Parola oluşturulup bir kez gösterilir.') }}</span></span>
                        </label>
                    @else
                        <p class="mt-3 text-[13px] np-muted">{{ __('Güçlü bir parola oluşturulup bir kez gösterilir. Kullanıcı yalnızca bu sunucudan (localhost) bağlanabilir.') }}</p>
                    @endif
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Oluştur') }}</button></div>

                @elseif ($modal === 'grant')
                    <h2 id="dbm-title" class="text-xl font-bold">{{ __('Veritabanı yetkisi') }}</h2>
                    <p class="mt-1 text-sm np-muted">{{ __(':d hesabının kullanıcıları ve veritabanları.', ['d' => $accounts[$mAccount]->domain ?? $mAccount]) }}</p>
                    <div class="mt-5 grid gap-3 sm:grid-cols-2">
                        <div class="flex flex-col gap-2"><label for="dbm-db" class="text-[13px] font-semibold">{{ __('Veritabanı') }}</label>
                            <select id="dbm-db" wire:model="mDb" class="np-input font-mono"><option value="">{{ __('Seç') }}</option>@foreach ($modalDbs as $n)<option value="{{ $n }}" @selected($mDb === $n)>{{ $n }}</option>@endforeach</select>{!! $err('mDb') !!}</div>
                        <div class="flex flex-col gap-2"><label for="dbm-u" class="text-[13px] font-semibold">{{ __('Kullanıcı') }}</label>
                            <select id="dbm-u" wire:model="mUser" class="np-input font-mono"><option value="">{{ __('Seç') }}</option>@foreach ($modalUsers as $n)<option value="{{ $n }}" @selected($mUser === $n)>{{ $n }}</option>@endforeach</select>{!! $err('mUser') !!}</div>
                    </div>
                    <fieldset class="mt-4">
                        <legend class="mb-2 text-[13px] font-semibold">{{ __('Yetki') }}</legend>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            @foreach (['all' => __('Tam yetki'), 'readonly' => __('Salt okunur'), 'custom' => \App\Support\Locale::c('Özel', 'yetki'), 'none' => __('Yetkiyi kaldır')] as $k => $t)
                                <label class="cursor-pointer rounded-xl border-2 px-2 py-2.5 text-center text-[13px] font-semibold" style="border-color:{{ $mLevel === $k ? 'var(--accent)' : 'var(--border)' }};background:{{ $mLevel === $k ? 'var(--accent-soft)' : 'var(--surface-2)' }}">
                                    <input type="radio" wire:model.live="mLevel" value="{{ $k }}" class="sr-only" @checked($mLevel === $k)>{{ __($t) }}</label>
                            @endforeach
                        </div>
                        <p class="mt-2 text-[12px] np-muted">
                            @switch($mLevel)
                                @case('all') {{ __('Uygulamalar (WordPress, Laravel, e-ticaret) için. Aşağıdaki :n yetkinin tamamı; başka kullanıcıya yetki verme (GRANT) hiçbir zaman verilmez.', ['n' => count($mPrivs)]) }} @break
                                @case('readonly') {{ __('Raporlama, yedekleme ya da dışarıdan veri çekme için: yalnızca okur, hiçbir şeyi değiştiremez.') }} @break
                                @case('custom') {{ __('Yalnızca işaretlediğin yetkiler verilir.') }} @break
                                @default {{ __('Kullanıcı bu veritabanına artık bağlanamaz; kullanıcı ve veriler silinmez.') }}
                            @endswitch
                        </p>
                        {!! $err('mLevel') !!}
                        <div class="mt-3 flex max-h-[38vh] flex-col gap-3 overflow-y-auto rounded-xl border p-3" style="border-color:var(--border)">
                            @foreach (collect(config('db-privileges'))->groupBy(0, true) as $group => $items)
                                <div>
                                    <p class="mb-1.5 text-[12px] font-bold uppercase tracking-wide np-muted">{{ __($group) }}</p>
                                    <div class="grid gap-1.5 sm:grid-cols-2">
                                        @foreach ($items as $key => [, $name, $desc])
                                            <label class="flex cursor-pointer items-start gap-2.5 rounded-lg px-2.5 py-2" style="background:var(--surface-2)" title="{{ __($desc) }}">
                                                <input type="checkbox" wire:model.live="mPrivs" value="{{ $key }}" class="mt-0.5 h-4 w-4 flex-none" style="accent-color:var(--accent)" @checked(in_array($key, $mPrivs, true))>
                                                <span class="min-w-0 text-[13px] leading-snug"><span class="font-semibold">{{ __($name) }}</span><span class="block text-[12px] np-muted">{{ __($desc) }}</span></span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Uygula') }}</button></div>

                @elseif ($modal === 'password')
                    <h2 id="dbm-title" class="text-xl font-bold">{{ __('Yeni parola oluşturulsun mu?') }}</h2>
                    <p class="mt-2 text-sm np-muted"><span class="font-mono font-semibold" style="color:var(--text)">{{ $mUser }}</span> {{ __('için yeni bir parola oluşturulur. Bu kullanıcıyı kullanan sitelerin ayar dosyasını (ör. wp-config.php) güncellemen gerekir.') }}</p>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Parolayı değiştir') }}</button></div>

                @elseif ($modal === 'deleteUser')
                    <h2 id="dbm-title" class="text-xl font-bold">{{ __('Kullanıcı silinsin mi?') }}</h2>
                    <p class="mt-2 text-sm np-muted"><span class="font-mono font-semibold" style="color:var(--text)">{{ $mUser }}</span> {{ __('silinir; veritabanları ve içindeki veriler kalır. Bu kullanıcıyla bağlanan siteler çalışmaz hale gelir.') }}</p>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Sil') }}</button></div>

                @elseif ($modal === 'deleteDb')
                    <h2 id="dbm-title" class="text-xl font-bold">{{ __('Veritabanı silinsin mi?') }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Silmeden önce tam yedek alınır ve sunucuda karantina klasöründe saklanır. Yedek alınamazsa silme yapılmaz.') }}</p>
                    <div class="mt-4 flex flex-col gap-2">
                        <label for="dbm-confirm" class="text-[13px] font-semibold">{!! \App\Support\Locale::html('Onaylamak için :x yaz', ['x' => '<span class="font-mono">'.e($mDb).'</span>']) !!}</label>
                        <input id="dbm-confirm" wire:model="confirm" class="np-input font-mono" autocomplete="off" spellcheck="false" autofocus>
                        {!! $err('confirm') !!}
                    </div>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled"><span wire:loading.remove wire:target="save">{{ __('Yedekle ve sil') }}</span><span wire:loading wire:target="save">{{ __('Yedekleniyor…') }}</span></button></div>

                @elseif ($modal === 'credentials' && $credentials)
                    <h2 id="dbm-title" class="text-xl font-bold">{{ __('Bağlantı bilgileri') }}</h2>
                    <p class="mt-1 text-sm np-muted">{{ __('Parola yalnızca şimdi gösterilir; bir yere kaydet.') }}</p>
                    <div class="mt-5 flex flex-col gap-3">
                        @isset($credentials['db'])<x-copy-field label="Veritabanı" :value="$credentials['db']" />@endisset
                        <x-copy-field label="Kullanıcı" :value="$credentials['user']" />
                        <x-copy-field label="Parola" :value="$credentials['password']" />
                        <x-copy-field label="Sunucu" value="localhost" />
                    </div>
                    <div class="mt-6 flex justify-end"><button type="button" wire:click="close" class="np-btn np-btn-primary">{{ __('Kaydettim') }}</button></div>
                @endif
            </form>
        </div>
    @endif
</div>
