@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $levelName = ['all' => __('tam yetki'), 'readonly' => __('salt okunur'), 'custom' => __('özel')];
    $modalC = 'np-rise w-full rounded-3xl border p-7';
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $copy = '$copy($el.dataset.v)'; // CSP uyumlu yardımcı (#108)
@endphp
<div class="flex flex-col gap-6" x-data>
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Veritabanları') }}</h1>
            <p class="mt-1.5 max-w-[720px] text-[15px] np-muted">{{ __('MariaDB veritabanların ve kullanıcıların. Adlar hesabının önekiyle başlar (:p…). Siteden bağlanırken sunucu adı localhost.', ['p' => $prefix]) }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($pma)
                <form method="POST" action="{{ route('u.pma.open') }}" target="_blank">
                    @csrf
                    <button type="submit" class="np-btn inline-flex items-center gap-2" @disabled(! $dbs)><x-icon name="external" :size="16" />phpMyAdmin</button>
                </form>
            @endif
            <button type="button" wire:click="open('user')" class="np-btn">{{ __('Kullanıcı ekle') }}</button>
            <button type="button" wire:click="open('create')" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="plus" :size="16" />{{ __('Veritabanı oluştur') }}</button>
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <p class="text-[13px] np-muted">{{ __(':n / :l veritabanı kullanılıyor', ['n' => count($dbs), 'l' => $limit === -1 ? '∞' : $limit]) }}</p>

    <section class="flex flex-col gap-2.5">
        @forelse ($dbs as $d)
            <article wire:key="db-{{ $d['name'] }}" class="np-card np-rise flex flex-col gap-3 !p-5">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="grid h-9 w-9 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="db" :size="16" /></span>
                    <span class="font-mono font-bold">{{ $d['name'] }}</span>
                    <span class="text-[13px] np-muted">{{ number_format($d['size_mb'], 1, ',', '.') }} MB · {{ __(':n tablo', ['n' => $d['tables']]) }}</span>
                    <div class="ml-auto flex gap-2">
                        <button type="button" wire:click="open('grant', '{{ $d['name'] }}')" class="np-btn !py-1.5 text-[13px]">{{ __('Kullanıcı yetkilendir') }}</button>
                        <button type="button" wire:click="export('{{ $d['name'] }}')" class="np-btn !py-1.5 text-[13px]" wire:loading.attr="disabled" wire:target="export('{{ $d['name'] }}')"><span wire:loading.remove wire:target="export('{{ $d['name'] }}')">{{ __('Dışa aktar') }}</span><span wire:loading wire:target="export('{{ $d['name'] }}')">{{ __('Aktarılıyor…') }}</span></button>
                        <button type="button" wire:click="open('import', '{{ $d['name'] }}')" class="np-btn !py-1.5 text-[13px]">{{ __('İçe aktar') }}</button>
                        <button type="button" wire:click="open('deleteDb', '{{ $d['name'] }}')" class="np-btn !py-1.5 text-[13px]" aria-label="{{ __(':n sil', ['n' => $d['name']]) }}"><x-icon name="trash" :size="14" /></button>
                    </div>
                </div>
                @if ($d['users'])
                    <div class="flex flex-wrap gap-2">
                        @foreach ($d['users'] as $u)<button type="button" wire:click="open('grant', '{{ $d['name'] }}', '{{ $u['user'] }}')" class="np-badge hover:opacity-80" style="background:var(--surface-2)" title="{{ implode(', ', $u['privileges'] ?? []) }} — {{ __('değiştirmek için tıkla') }}"><span class="font-mono">{{ $u['user'] }}</span> · {{ $levelName[$u['level']] ?? $u['level'] }}{{ $u['level'] === 'custom' ? ' ('.count($u['privileges'] ?? []).')' : '' }}</button>@endforeach
                    </div>
                @else
                    <p class="text-[13px] np-muted">{{ __('Bu veritabanına yetkili kullanıcı yok.') }}</p>
                @endif
            </article>
        @empty
            <div class="np-card flex flex-col items-center gap-2 py-12 text-center"><span class="np-muted"><x-icon name="db" :size="30" /></span>
                <h2 class="text-lg font-bold">{{ __('Henüz veritabanın yok') }}</h2><p class="text-sm np-muted">{{ __('WordPress gibi bir uygulama kuracaksan önce bir veritabanı oluştur.') }}</p></div>
        @endforelse
    </section>

    @if ($users)
        <section class="flex flex-col gap-2">
            <h2 class="text-[15px] font-bold">{{ __('Veritabanı kullanıcıları') }}</h2>
            <div class="np-card !p-0">
                @foreach ($users as $u)
                    <div wire:key="u-{{ $u['user'] }}" class="flex flex-wrap items-center gap-3 border-t px-5 py-3 text-sm first:border-t-0" style="border-color:var(--border)">
                        <span class="font-mono font-semibold">{{ $u['user'] }}</span>
                        <span class="text-[12px] np-muted">{{ $u['dbs'] ? implode(', ', $u['dbs']) : __('veritabanı yetkisi yok') }}</span>
                        <div class="ml-auto flex gap-2">
                            <button type="button" wire:click="open('password', '', '{{ $u['user'] }}')" class="np-btn !py-1.5 text-[13px]">{{ __('Yeni parola') }}</button>
                            <button type="button" wire:click="open('deleteUser', '', '{{ $u['user'] }}')" class="np-btn !py-1.5 text-[13px]" aria-label="{{ __(':n sil', ['n' => $u['user']]) }}"><x-icon name="trash" :size="14" /></button>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <livewire:customer.remote-access />

    @if ($modal)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[10vh]" style="background:var(--scrim)" x-on:keydown.escape.window="$wire.close()" wire:key="m-{{ $modal }}">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="dm-title" class="{{ $modalC }} {{ $modal === 'grant' ? 'max-w-[760px]' : 'max-w-[520px]' }}" style="{{ $mstyle }}" x-trap.noscroll="true">
                @if ($modal === 'create')
                    <h2 id="dm-title" class="text-xl font-bold">{{ __('Veritabanı oluştur') }}</h2>
                    <div class="mt-5 flex flex-col gap-2"><label for="dm-n" class="text-[13px] font-semibold">{{ __('Ad') }}</label>
                        <div class="flex items-center rounded-xl border" style="border-color:var(--border)"><span class="px-3 font-mono text-sm np-muted">{{ $prefix }}</span><input id="dm-n" wire:model="mName" class="np-input !border-0 font-mono" placeholder="wordpress" autofocus spellcheck="false"></div>{!! $err('mName') !!}</div>
                    <label class="mt-4 flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model="withUser" class="mt-1"><span class="text-sm">{{ __('Aynı adla bir kullanıcı da oluştur ve tam yetki ver (parola bir kez gösterilir)') }}</span></label>
                @elseif ($modal === 'user')
                    <h2 id="dm-title" class="text-xl font-bold">{{ __('Kullanıcı ekle') }}</h2>
                    <div class="mt-5 flex flex-col gap-2"><label for="dm-u" class="text-[13px] font-semibold">{{ __('Kullanıcı adı') }}</label>
                        <div class="flex items-center rounded-xl border" style="border-color:var(--border)"><span class="px-3 font-mono text-sm np-muted">{{ $prefix }}</span><input id="dm-u" wire:model="mUser" class="np-input !border-0 font-mono" autofocus spellcheck="false"></div>{!! $err('mUser') !!}</div>
                @elseif ($modal === 'grant')
                    <h2 id="dm-title" class="text-xl font-bold">{{ __(':db için yetki', ['db' => $mDb]) }}</h2>
                    <div class="mt-5 flex flex-col gap-4">
                        <div class="flex flex-col gap-2"><label for="dm-gu" class="text-[13px] font-semibold">{{ __('Kullanıcı') }}</label>
                            <select id="dm-gu" wire:model.live="mUser" class="np-input font-mono"><option value="">{{ __('Seç') }}</option>@foreach ($users as $u)<option value="{{ $u['user'] }}">{{ $u['user'] }}</option>@endforeach</select></div>
                        <fieldset>
                            <legend class="mb-2 text-[13px] font-semibold">{{ __('Yetki') }}</legend>
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                @foreach (['all' => __('Tam yetki'), 'readonly' => __('Salt okunur'), 'custom' => \App\Support\Locale::c('Özel', 'yetki'), 'none' => __('Yetkiyi kaldır')] as $k => $t)
                                    <label class="cursor-pointer rounded-xl border-2 px-2 py-2.5 text-center text-[13px] font-semibold" style="border-color:{{ $mLevel === $k ? 'var(--accent)' : 'var(--border)' }};background:{{ $mLevel === $k ? 'var(--accent-soft)' : 'var(--surface-2)' }}">
                                        <input type="radio" wire:model.live="mLevel" value="{{ $k }}" class="sr-only" @checked($mLevel === $k)>{{ $t }}</label>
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
                            <p class="mt-3 text-[12px] np-muted">{{ __('Yetkiler yalnızca bu veritabanında geçerlidir; kullanıcı başka veritabanlarına ya da sunucu ayarlarına erişemez. Kutucukları işaretleyerek ayrıntılı seçebilirsin.') }}</p>
                            <div class="mt-2 flex max-h-[38vh] flex-col gap-3 overflow-y-auto rounded-xl border p-3" style="border-color:var(--border)">
                                @foreach (collect(config('db-privileges'))->groupBy(0, true) as $group => $items)
                                    <div>
                                        <p class="mb-1.5 text-[12px] font-bold uppercase tracking-wide np-muted">{{ __($group) }}</p>
                                        <div class="grid gap-1.5 sm:grid-cols-2">
                                            @foreach ($items as $key => [, $name, $desc])
                                                <label class="flex cursor-pointer items-start gap-2.5 rounded-lg px-2.5 py-2" style="background:var(--surface-2)">
                                                    <input type="checkbox" wire:model.live="mPrivs" value="{{ $key }}" class="mt-0.5 h-4 w-4 flex-none" style="accent-color:var(--accent)" @checked(in_array($key, $mPrivs, true))>
                                                    <span class="min-w-0 text-[13px] leading-snug"><span class="font-semibold">{{ __($name) }}</span><span class="block text-[12px] np-muted">{{ __($desc) }}</span></span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    </div>
                @elseif ($modal === 'password')
                    <h2 id="dm-title" class="text-xl font-bold">{{ __('Yeni parola') }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __(':u için yeni ve güçlü bir parola oluşturulur. Bu kullanıcıyı kullanan sitenin ayar dosyasını (ör. wp-config.php) güncellemen gerekir.', ['u' => $mUser]) }}</p>
                @elseif ($modal === 'deleteDb')
                    <h2 id="dm-title" class="text-xl font-bold">{{ __('Veritabanını sil') }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Silmeden önce bir yedek alınır ve sunucuda saklanır. Onaylamak için :db yaz.', ['db' => $mDb]) }}</p>
                    <input wire:model="confirm" class="np-input mt-4 font-mono" autocomplete="off" spellcheck="false">{!! $err('confirm') !!}
                @elseif ($modal === 'import')
                    <h2 id="dm-title" class="text-xl font-bold">{{ __(':db içine aktar', ['db' => $mDb]) }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Bir .sql ya da .sql.gz döküm dosyasını bu veritabanına yükler. Dosyayı önce Dosya yöneticisi ya da SFTP ile hesabına yükle (ör. backups klasörüne). Aynı adlı tablolar dökümdekiyle değiştirilir; emin değilsen önce Dışa aktar ile yedek al.') }}</p>
                    <div class="mt-4 flex flex-col gap-2"><label for="dm-p" class="text-[13px] font-semibold">{{ __('Dosya') }}</label>
                        @if ($sqlFiles)
                            <select id="dm-p" wire:model="mPath" class="np-input font-mono text-[13px]">@foreach ($sqlFiles as $f)<option value="{{ $f }}">{{ $f }}</option>@endforeach</select>
                        @else
                            <input id="dm-p" wire:model="mPath" class="np-input font-mono" placeholder="backups/yedek.sql.gz" spellcheck="false">
                            <p class="text-[12px] np-muted">{{ __('Home klasörüne göre yol. backups ve public_html klasörlerinde .sql dosyası bulunamadı.') }}</p>
                        @endif
                        {!! $err('mPath') !!}</div>
                    <p class="mt-3 text-[12px] np-muted">{{ __('İçe aktarma, bu veritabanına tam yetkili kullanıcınla yapılır; döküm başka veritabanlarına dokunamaz.') }}</p>
                @elseif ($modal === 'deleteUser')
                    <h2 id="dm-title" class="text-xl font-bold">{{ __('Kullanıcıyı sil') }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __(':u silinecek; bu kullanıcıyla bağlanan siteler çalışmaz.', ['u' => $mUser]) }}</p>
                @elseif ($modal === 'credentials' && $credentials)
                    <h2 id="dm-title" class="text-xl font-bold">{{ __('Bağlantı bilgileri') }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Parola bir daha gösterilmez; şimdi kopyala.') }}</p>
                    <dl class="mt-4 grid grid-cols-[120px_1fr] items-center gap-y-2 rounded-xl p-4 text-sm" style="background:var(--surface-2)">
                        @if ($credentials['db'] ?? null)<dt class="np-muted">{{ __('Veritabanı') }}</dt><dd class="font-mono">{{ $credentials['db'] }}</dd>@endif
                        <dt class="np-muted">{{ __('Kullanıcı') }}</dt><dd class="font-mono">{{ $credentials['user'] }}</dd>
                        <dt class="np-muted">{{ __('Parola') }}</dt><dd class="flex items-center gap-2"><span class="break-all font-mono">{{ $credentials['password'] }}</span><button type="button" class="np-btn !py-1 text-[12px]" data-v="{{ $credentials['password'] }}" x-on:click="{{ $copy }}">{{ __('Kopyala') }}</button></dd>
                        <dt class="np-muted">{{ __('Sunucu') }}</dt><dd class="font-mono">localhost</dd>
                    </dl>
                @endif
                {!! $err('form') !!}
                <div class="mt-6 flex justify-end gap-2">
                    @if ($modal === 'credentials')
                        <button type="button" wire:click="close" class="np-btn np-btn-primary">{{ __('Kapat') }}</button>
                    @else
                        <button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ in_array($modal, ['deleteDb', 'deleteUser'], true) ? __('Sil') : ($modal === 'password' ? __('Parola oluştur') : ($modal === 'import' ? __('İçe aktar') : __('Kaydet'))) }}</button>
                    @endif
                </div>
            </form>
        </div>
    @endif
</div>
