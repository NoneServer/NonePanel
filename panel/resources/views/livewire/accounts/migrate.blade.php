@php
    $mode = $s['mode'] ?? null;
    $scanned = ! empty($s['scanned']) && ! str_starts_with((string) ($s['scanned'] ?? ''), '0001');
    $closed = $s['closed'] ?? false;
    $stepLabel = ['files' => __('Dosyalar'), 'dbs' => __('Veritabanları'), 'dns' => __('DNS kayıtları'), 'cron' => __('Zamanlanmış görevler'), 'mail' => __('E-posta')];
    $stateStyle = fn ($st) => match ($st) {
        'done' => 'background:var(--success-soft);color:var(--success)',
        'warn' => 'background:var(--warning-soft);color:var(--warning)',
        'failed' => 'background:var(--accent-soft);color:var(--accent-text)',
        'running' => 'background:var(--info-soft);color:var(--text)',
        default => 'background:var(--surface-2);color:var(--text-muted)',
    };
    $stateLabel = fn ($st) => match ($st) {
        'done' => __('Tamam'), 'warn' => __('Uyarı'), 'failed' => __('Başarısız'), 'running' => __('Sürüyor'),
        'queued' => __('Sırada'), 'skipped' => __('Atlandı'), default => __('Bekliyor'),
    };
    $mb = fn ($v) => $v >= 1024 ? \App\Support\Locale::num($v / 1024, 1).' GB' : \App\Support\Locale::num($v, $v < 10 ? 1 : 0).' MB';
@endphp
<div class="flex flex-col gap-6" @if ($s['running'] ?? false) wire:poll.3s="poll" @endif>
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <a href="{{ route('accounts.index') }}" wire:navigate class="text-[13px] font-semibold np-muted hover:underline">{{ __('← Hesaplar') }}</a>
            <h1 class="mt-1 text-[30px] font-bold tracking-[-0.6px]">{{ __('Eski sunucudan taşıma') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('CWP ya da başka bir sunucudaki hesapları dosyaları, veritabanları, DNS kayıtları ve zamanlanmış görevleriyle bu sunucuya al. Eski sunucuda hiçbir şey değişmez; alan adını hazır olduğunda yönlendirirsin.') }}</p>
        </div>
        @if ($sid)
            <button type="button" wire:click="back" class="np-btn inline-flex items-center gap-2"><x-icon name="list" :size="17" />{{ __('Tüm taşımalar') }}</button>
        @endif
    </section>

    @if ($error)
        <div class="flex items-start gap-3 rounded-xl p-3.5 text-sm" role="alert" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="alert" :size="20" /><span>{{ $error }}</span></div>
    @endif

    @if (! $sid)
        {{-- 1. yöntem --}}
        <section class="np-card np-rise flex flex-col gap-5">
            <h2 class="text-lg font-bold">{{ __('Nereden alınacak?') }}</h2>
            <div class="grid gap-3 md:grid-cols-2" role="radiogroup" aria-label="{{ __('Taşıma yöntemi') }}">
                @foreach (['ssh' => ['server', __('Eski sunucudan çek (SSH)'), __('Eski sunucuya geçici bir anahtarla bağlanılır, hesaplar oradan doğrudan alınır. Root parolası istenmez. Önerilen yol.')],
                           'archive' => ['box', __('Yedek dosyasından al'), __('Bu sunucuya yüklediğin bir yedek (.tar.gz, .tar) ya da yedek klasörü. CWP, cPanel ve düz home/kullanıcı yedekleri tanınır.')]] as $k => [$ic, $t, $d])
                    <label wire:key="m-{{ $k }}" class="flex cursor-pointer gap-3.5 rounded-2xl border-2 p-4 transition-colors" style="border-color:{{ $this->mode === $k ? 'var(--accent)' : 'var(--border)' }};background:{{ $this->mode === $k ? 'var(--accent-soft)' : 'var(--surface-2)' }}">
                        <input type="radio" wire:model.live="mode" value="{{ $k }}" class="sr-only">
                        <span class="grid h-11 w-11 flex-none place-items-center rounded-xl" style="background:var(--surface);color:var(--accent-text)"><x-icon :name="$ic" /></span>
                        <span class="flex flex-col gap-1"><span class="font-bold">{{ $t }}</span><span class="text-[13px] np-muted">{{ $d }}</span></span>
                    </label>
                @endforeach
            </div>

            @if ($this->mode === 'ssh')
                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox" wire:model.live="restrict" class="mt-0.5 h-4 w-4">
                    <span><span class="font-semibold">{{ __('Anahtar yalnızca bu sunucunun IP adresinden kullanılabilsin') }}</span><span class="block text-[13px] np-muted">{{ __('Anahtar ele geçse bile başka bir yerden eski sunucuya bağlanılamaz. Bu sunucu eski sunucuya başka bir adresle (NAT) çıkıyorsa o adresi yaz.') }}</span></span>
                </label>
                @if ($restrict)
                    <div class="flex max-w-[360px] flex-col gap-2">
                        <label for="fromIp" class="text-[13px] font-semibold">{{ __('Bu sunucunun çıkış IP adresi') }}</label>
                        <input id="fromIp" wire:model="fromIp" class="np-input font-mono" inputmode="decimal" autocomplete="off" spellcheck="false">
                        @error('fromIp')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endif
            @else
                <div class="flex flex-col gap-2">
                    <label for="path" class="text-[13px] font-semibold">{{ __('Yedek dosyasının ya da klasörünün yolu') }}</label>
                    <input id="path" wire:model="path" class="np-input font-mono" placeholder="/root/yedekler/ali.tar.gz" autocomplete="off" spellcheck="false">
                    @error('path')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@else
                    <p class="text-[12px] np-muted">{{ __('Dosyayı SFTP/scp ile root olarak bu sunucuya yükle (ör. /root/yedekler). CWP\'de yedekler eski sunucuda /backup ya da /newbackup altındadır. Büyük arşivlerin taranması birkaç dakika sürebilir.') }}</p>@enderror
                </div>
            @endif
            <div class="flex justify-end">
                <button type="button" wire:click="start" class="np-btn np-btn-primary inline-flex items-center gap-2" wire:loading.attr="disabled" wire:target="start">
                    <x-icon name="chevron" :size="17" />{{ $this->mode === 'ssh' ? __('Anahtar üret') : __('Yedeği tara') }}
                </button>
            </div>
        </section>

        @if ($sessions)
            <section class="np-card np-rise">
                <h2 class="text-lg font-bold">{{ __('Önceki taşımalar') }}</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="np-table w-full text-sm">
                        <thead><tr><th class="text-left">{{ __('Kaynak') }}</th><th class="text-left">{{ __('Tarih') }}</th><th class="text-left">{{ __('Hesap') }}</th><th class="text-left">{{ __('Durum') }}</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($sessions as $x)
                                <tr wire:key="ses-{{ $x['id'] }}">
                                    <td class="font-mono">{{ $x['mode'] === 'ssh' ? ($x['host'] ?: __('(bağlanılmadı)')) : $x['path'] }}</td>
                                    <td>{{ \Illuminate\Support\Carbon::parse($x['created'])->timezone(config('app.timezone'))->translatedFormat('j M H:i') }}</td>
                                    <td>{{ __(':d / :n taşındı', ['d' => $x['done'], 'n' => $x['items']]) }}@if ($x['failed']) · <span style="color:var(--accent-text)">{{ __(':n başarısız', ['n' => $x['failed']]) }}</span>@endif</td>
                                    <td>{{ $x['closed'] ? __('Kapatıldı') : \App\Support\Locale::c('Açık', 'taşıma') }}</td>
                                    <td class="text-right"><button type="button" wire:click="open('{{ $x['id'] }}')" class="np-btn !h-9 !px-3 text-[13px]">{{ \App\Support\Locale::c('Aç', 'taşıma') }}</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    @else
        {{-- 2. bağlantı / kaynak --}}
        @if ($mode === 'ssh' && ! $closed)
            <section class="np-card np-rise flex flex-col gap-4">
                <div class="flex items-center gap-3">
                    <span class="grid h-8 w-8 flex-none place-items-center rounded-full text-sm font-bold" style="background:var(--accent-soft);color:var(--accent-text)">1</span>
                    <h2 class="text-lg font-bold">{{ __('Anahtarı eski sunucuya ekle') }}</h2>
                </div>
                <p class="text-sm np-muted">{{ __('Eski sunucuda root olarak (SSH ya da CWP\'nin terminali) şu komutu bir kez çalıştır. Anahtar yalnızca bu taşıma içindir; taşımayı bitirdiğinde eski sunucudan otomatik silinir.') }}</p>
                <x-copy-field label="Komut" :value="'mkdir -p /root/.ssh && chmod 700 /root/.ssh && echo '.escapeshellarg($s['pubkey'] ?? '').' >> /root/.ssh/authorized_keys && chmod 600 /root/.ssh/authorized_keys'" />
                <div class="flex items-center gap-3">
                    <span class="grid h-8 w-8 flex-none place-items-center rounded-full text-sm font-bold" style="background:var(--accent-soft);color:var(--accent-text)">2</span>
                    <h2 class="text-lg font-bold">{{ __('Bağlan ve hesapları tara') }}</h2>
                </div>
                <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_140px_auto] sm:items-end">
                    <div class="flex flex-col gap-2">
                        <label for="host" class="text-[13px] font-semibold">{{ __('Eski sunucunun adresi') }}</label>
                        <input id="host" wire:model="host" class="np-input font-mono" placeholder="203.0.113.20" autocomplete="off" spellcheck="false">
                    </div>
                    <div class="flex flex-col gap-2">
                        <label for="port" class="text-[13px] font-semibold">{{ __('SSH portu') }}</label>
                        <input id="port" type="number" wire:model="port" min="1" max="65535" class="np-input font-mono">
                    </div>
                    <button type="button" wire:click="scan" class="np-btn np-btn-primary inline-flex items-center justify-center gap-2" wire:loading.attr="disabled" wire:target="scan"><x-icon name="refresh" :size="17" />{{ $scanned ? __('Yeniden tara') : __('Bağlan ve tara') }}</button>
                </div>
                @error('host')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                @error('scan')<div class="flex items-start gap-3 rounded-xl p-3.5 text-sm" role="alert" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="alert" :size="20" /><span>{{ $message }}</span></div>@enderror
                <p wire:loading wire:target="scan" class="text-[13px] np-muted" role="status">{{ __('Eski sunucu taranıyor; hesap sayısına göre bir dakika kadar sürebilir…') }}</p>
                @if ($scanned)
                    <p class="text-[13px] np-muted">{{ __('Bağlanılan sunucu: :h (:ip)', ['h' => $s['src_host'] ?: $s['host'], 'ip' => implode(', ', $s['src_ips'] ?? [])]) }} · {{ __('anahtar parmak izi') }} <span class="font-mono">{{ $s['fingerprint'] }}</span>@if (($s['panel'] ?? '') === 'cwp') · CWP @endif</p>
                @endif
            </section>
        @elseif ($mode === 'archive')
            <section class="np-card np-rise flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0"><div class="text-[13px] np-muted">{{ __('Yedek') }}</div><div class="truncate font-mono">{{ $s['path'] }}</div></div>
                @unless ($closed)<button type="button" wire:click="scan" class="np-btn inline-flex items-center gap-2" wire:loading.attr="disabled" wire:target="scan"><x-icon name="refresh" :size="17" />{{ __('Yeniden tara') }}</button>@endunless
                @error('scan')<div class="flex w-full items-start gap-3 rounded-xl p-3.5 text-sm" role="alert" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="alert" :size="20" /><span>{{ $message }}</span></div>@enderror
                <p wire:loading wire:target="scan" class="w-full text-[13px] np-muted" role="status">{{ __('Yedek taranıyor…') }}</p>
            </section>
        @endif

        @foreach ($s['notes'] ?? [] as $n)
            <div class="rounded-xl p-3.5 text-[13px]" style="background:var(--warning-soft);color:var(--text)">{{ $n }}</div>
        @endforeach

        {{-- 3. hesaplar --}}
        @if ($scanned && ! $closed && ($s['accounts'] ?? []))
            <section class="np-card np-rise flex flex-col gap-4">
                <div class="flex items-center gap-3">
                    <span class="grid h-8 w-8 flex-none place-items-center rounded-full text-sm font-bold" style="background:var(--accent-soft);color:var(--accent-text)">{{ $mode === 'ssh' ? 3 : 1 }}</span>
                    <h2 class="text-lg font-bold">{{ __('Taşınacak hesapları seç') }}</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="np-table w-full text-sm">
                        <thead><tr><th class="w-8"><span class="sr-only">{{ __('Seç') }}</span></th><th class="text-left">{{ __('Eski hesap') }}</th><th class="text-left">{{ __('Ana alan adı') }}</th><th class="text-left">{{ __('Yeni kullanıcı adı') }}</th><th class="text-left">{{ __('İçerik') }}</th></tr></thead>
                        <tbody>
                            @foreach ($s['accounts'] as $a)
                                @php $u = $a['username']; $done = collect($s['items'] ?? [])->contains(fn ($i) => $i['source'] === $u && $i['state'] !== 'failed'); @endphp
                                <tr wire:key="acc-{{ $u }}" class="align-top">
                                    <td class="pt-4"><input type="checkbox" wire:model.live="plan.{{ $u }}.on" class="h-4 w-4" aria-label="{{ __(':u taşınsın', ['u' => $u]) }}" @disabled($done)></td>
                                    <td class="pt-3.5"><div class="font-mono font-semibold">{{ $u }}</div>@if ($done)<div class="text-[12px]" style="color:var(--success)">{{ __('taşındı') }}</div>@endif @if ($a['email'] ?? '')<div class="text-[12px] np-muted">{{ $a['email'] }}</div>@endif</td>
                                    <td><input wire:model.blur="plan.{{ $u }}.domain" class="np-input !h-10 min-w-[180px] font-mono text-[13px]" placeholder="{{ __('ornek.com') }}" aria-label="{{ __('Ana alan adı') }}" @disabled($done)>
                                        @if ($a['domains'])<div class="mt-1 text-[12px] np-muted">+ {{ collect($a['domains'])->pluck('name')->take(4)->join(', ') }}@if (count($a['domains']) > 4) {{ __('ve :n tane daha', ['n' => count($a['domains']) - 4]) }}@endif</div>@endif</td>
                                    <td><input wire:model.blur="plan.{{ $u }}.target" class="np-input !h-10 w-[150px] font-mono text-[13px]" maxlength="16" aria-label="{{ __('Yeni kullanıcı adı') }}" @disabled($done)>
                                        @if (isset($rowErrors[$u]))<p class="mt-1 text-[12px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $rowErrors[$u] }}</p>@endif</td>
                                    <td class="pt-3 text-[13px]">
                                        <div>@if ($a['has_home']){{ $a['disk_mb'] ? $mb($a['disk_mb']) : __('dosyalar') }}@else<span class="np-muted">{{ __('dosya yok') }}</span>@endif · {{ __(':n veritabanı', ['n' => count($a['dbs'])]) }}@if (count($a['zones'])) · {{ __('DNS: :n bölge', ['n' => count($a['zones'])]) }}@endif @if ($a['cron'] > 0) · {{ __(':n zamanlanmış görev', ['n' => $a['cron']]) }}@elseif ($a['cron'] < 0) · {{ __('zamanlanmış görevler') }}@endif</div>
                                        @if (count($a['mail']))<div class="text-[12px] {{ ($a['mail_movable'] ?? false) ? 'np-muted' : '' }}" @unless ($a['mail_movable'] ?? false) style="color:var(--warning)" @endunless>{{ ($a['mail_movable'] ?? false) ? __(':n e-posta kutusu', ['n' => count($a['mail'])]).(($a['mail_aliases'] ?? 0) ? ' · '.__(':n yönlendirme', ['n' => $a['mail_aliases']]) : '') : __(':n e-posta kutusu (yalnızca SSH ile taşınır)', ['n' => count($a['mail'])]) }}</div>@endif
                                        @foreach ($a['notes'] as $n)<div class="text-[12px] np-muted">{{ $n }}</div>@endforeach
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="flex flex-col gap-2">
                        <label for="pkg" class="text-[13px] font-semibold">{{ __('Paket') }}</label>
                        <select id="pkg" wire:model="packageId" class="np-input">@foreach ($packages as $p)<option value="{{ $p->id }}">{{ $p->label() }}</option>@endforeach</select>
                    </div>
                    <div class="flex flex-col gap-2">
                        <label for="php" class="text-[13px] font-semibold">{{ __('PHP sürümü') }}</label>
                        <select id="php" wire:model="php" class="np-input">@foreach ($phps as $v)<option value="{{ $v }}">PHP {{ $v }}</option>@endforeach</select>
                    </div>
                </div>
                <fieldset class="flex flex-wrap gap-x-6 gap-y-2">
                    <legend class="mb-2 text-[13px] font-semibold">{{ __('Taşınacaklar') }}</legend>
                    @foreach (['files' => __('Dosyalar'), 'dbs' => __('Veritabanları'), 'dns' => __('DNS kayıtları'), 'cron' => __('Zamanlanmış görevler (kapalı eklenir)'), 'mail' => __('E-posta hesapları ve iletileri')] as $k => $l)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="what.{{ $k }}" class="h-4 w-4">{{ $l }}</label>
                    @endforeach
                </fieldset>
                <div class="rounded-xl p-3.5 text-[13px]" style="background:var(--info-soft);color:var(--text)">
                    {{ __('Her hesap seçilen paket ve PHP sürümüyle açılır, yeni bir panel parolası verilir. Veritabanı kullanıcıları eski parolalarıyla taşınır (sitelerin ayarları değişmez). Kullanıcı adı değişirse veritabanı adları da yeni öneki alır; WordPress, Laravel ve Joomla ayar dosyaları buna göre güncellenir. E-posta kutuları (SSH ile) iletileri ve eski parolalarıyla taşınır; MX kaydını bu sunucuya çevirince yeni e-postalar buraya gelir.') }}
                </div>
                @error('migrate')<div class="flex items-start gap-3 rounded-xl p-3.5 text-sm" role="alert" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="alert" :size="20" /><span>{{ $message }}</span></div>@enderror
                <div class="flex justify-end">
                    <button type="button" wire:click="migrate" class="np-btn np-btn-primary inline-flex items-center gap-2" wire:loading.attr="disabled" wire:target="migrate"><x-icon name="chevron" :size="17" />{{ __('Seçilenleri taşı') }}</button>
                </div>
            </section>
        @endif

        {{-- 4. ilerleme ve sonuç --}}
        @if ($s['items'] ?? [])
            <section class="np-card np-rise flex flex-col gap-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-lg font-bold">{{ __('Taşıma durumu') }}</h2>
                    @if (! $closed && ! ($s['running'] ?? false))
                        <button type="button" wire:click="$set('confirmClose', true)" class="np-btn inline-flex items-center gap-2"><x-icon name="check" :size="17" />{{ __('Taşımayı bitir') }}</button>
                    @endif
                </div>
                @foreach ($s['items'] as $i => $it)
                    <div wire:key="it-{{ $i }}" class="rounded-2xl border p-4" style="border-color:var(--border);background:var(--surface-2)">
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="font-mono font-semibold">{{ $it['source'] }} → {{ $it['target'] }}</span>
                            <span class="rounded-full px-2.5 py-0.5 text-[12px] font-semibold" style="{{ $stateStyle($it['state'] === 'queued' ? 'pending' : $it['state']) }}">{{ $stateLabel($it['state']) }}</span>
                            @if ($it['state'] === 'done' || $it['state'] === 'failed')<a href="{{ route('accounts.index', ['ara' => $it['target']]) }}" wire:navigate class="ml-auto text-[13px] font-semibold hover:underline" style="color:var(--accent-text)">{{ __('Hesaba git') }}</a>@endif
                        </div>
                        <ul class="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-5">
                            @foreach ($it['steps'] as $st)
                                <li class="flex flex-col gap-1 rounded-xl p-2.5" style="background:var(--surface)">
                                    <div class="flex items-center justify-between gap-2"><span class="text-[13px] font-semibold">{{ $stepLabel[$st['key']] ?? $st['key'] }}</span><span class="rounded-full px-2 py-0.5 text-[11px] font-semibold" style="{{ $stateStyle($st['state']) }}">{{ $stateLabel($st['state']) }}</span></div>
                                    @foreach ($st['detail'] as $d)<p class="break-words text-[12px] np-muted">{{ $d }}</p>@endforeach
                                </li>
                            @endforeach
                        </ul>
                        @if (isset($passwords[$it['target']]))
                            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                <x-copy-field label="Panel ve SFTP parolası" :value="$passwords[$it['target']]['password']" />
                                <p class="self-end text-[12px] np-muted">{{ __('Parola yalnızca şimdi gösterilir; unutulursa hesap listesinden yenisi üretilir.') }}</p>
                            </div>
                            @foreach ($passwords[$it['target']]['warnings'] as $w)<p class="mt-2 text-[12px]" style="color:var(--warning)">{{ $w }}</p>@endforeach
                        @endif
                        @if ($it['created'])
                            <div class="mt-3 rounded-xl p-3 text-[13px]" style="background:var(--warning-soft);color:var(--text)">
                                <div class="font-semibold">{{ __('Parolası bilinmeyen veritabanı kullanıcılarına yeni parola verildi:') }}</div>
                                @foreach ($it['created'] as $c)<div class="mt-1 font-mono">{{ $c }}</div>@endforeach
                                <div class="mt-1 text-[12px] np-muted">{{ __('Sitenin ayar dosyasına bu parolayı yaz.') }}</div>
                            </div>
                        @endif
                    </div>
                @endforeach
                @if (! ($s['running'] ?? false) && ! $closed)
                    <div class="rounded-xl p-3.5 text-[13px]" style="background:var(--info-soft);color:var(--text)">
                        <div class="font-semibold">{{ __('Sonraki adımlar') }}</div>
                        <ol class="mt-1.5 flex list-decimal flex-col gap-1 pl-5">
                            <li>{{ __('Siteleri yönlendirmeden önce dene: bilgisayarının hosts dosyasına bu sunucunun IP\'siyle alan adını yaz.') }}</li>
                            <li>{{ __('Alan adının nameserver\'larını ya da A kaydını bu sunucuya çevir; DNS yayılınca SSL sertifikası kendiliğinden alınır.') }}</li>
                            <li>{{ __('Zamanlanmış görevleri hesabın sayfasından aç (eski sunucuda kapattıktan sonra).') }}</li>
                            <li>{{ __('Her şey çalışınca "Taşımayı bitir" ile geçici anahtarı sil.') }}</li>
                        </ol>
                    </div>
                @endif
            </section>
        @endif

        @if ($closed)
            <div class="rounded-xl p-3.5 text-[13px]" style="background:var(--surface-2);color:var(--text)">{{ ($s['key_removed'] ?? false) ? __('Bu taşıma kapatıldı; geçici anahtar silindi.') : __('Bu taşıma kapatıldı. Geçici anahtar eski sunucudan silinemedi: /root/.ssh/authorized_keys dosyasında "nonepanel-migrate" içeren satırı elle sil.') }}</div>
        @endif
    @endif

    @if ($confirmClose)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[16vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('confirmClose', false)" wire:key="mc-modal">
            <div role="dialog" aria-modal="true" aria-labelledby="mc-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="mc-title" class="text-xl font-bold">{{ __('Taşıma bitirilsin mi?') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ $mode === 'ssh' ? __('Geçici anahtar eski sunucunun authorized_keys dosyasından ve buradan silinir; bu taşımayla yeniden bağlanılamaz. Taşınan hesaplar etkilenmez.') : __('Taşıma kapatılır; taşınan hesaplar etkilenmez. Yedek dosyası silinmez.') }}</p>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('confirmClose', false)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="closeSession" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Bitir') }}</button></div>
            </div>
        </div>
    @endif
</div>
