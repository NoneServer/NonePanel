@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $installed = $status['installed'] ?? false;
    $num = fn ($v, $d = 0) => \App\Support\Locale::num($v, $d);
    $limTxt = fn ($v) => (int) $v < 0 ? __('sınırsız') : $num($v);
    $mb = fn ($v) => (int) $v <= 0 ? __('kotasız') : ($v >= 1024 ? $num($v / 1024, fmod($v / 1024, 1) ? 1 : 0).' GB' : $v.' MB');
    $boxFull = $lim && (int) $lim['boxes'] >= 0 && $used['boxes'] >= (int) $lim['boxes'];
    $aliasFull = $lim && (int) $lim['aliases'] >= 0 && $used['aliases'] >= (int) $lim['aliases'];
@endphp
<div class="flex flex-col gap-6" @if ($showQueue) wire:poll.15s="loadQueue" @endif>
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('E-posta') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('Alan adlarındaki e-posta hesapları ve yönlendirmeler. İletiler hesabının klasöründe durur ve disk kotasından düşer; webmail her alan adında mail.alanadı adresinde.') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @unless ($isUser)
                @if ($installed)<button type="button" wire:click="toggleQueue" class="np-btn inline-flex items-center gap-2"><x-icon name="list" :size="16" />{{ __('Kuyruk') }}@if (($status['queue'] ?? 0) > 0)<span class="rounded-full px-2 py-0.5 text-[11px] font-bold" style="background:var(--warning-soft);color:var(--warning)">{{ $status['queue'] }}</span>@endif</button>@endif
                <select wire:model.live="account" class="np-input max-w-[220px]" aria-label="{{ __('Hesap') }}"><option value="">{{ __('Hesap seç…') }}</option>@foreach ($accounts as $a)<option value="{{ $a }}">{{ $a }}</option>@endforeach</select>
            @endunless
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if (! $installed)
        <div class="np-card flex flex-col items-center gap-2 py-12 text-center">
            <span class="np-muted"><x-icon name="mail" :size="32" /></span>
            <h2 class="text-lg font-bold">{{ $isUser ? __('E-posta şu an kullanılamıyor') : __('E-posta bileşeni kurulu değil') }}</h2>
            <p class="max-w-[520px] text-sm np-muted">{{ $isUser ? __('Sunucu yöneticisi e-postayı açınca e-posta hesaplarını buradan yönetebilirsin.') : __('Servisler → Bileşenler sayfasından "E-posta"yı kur. Postfix, Dovecot, Rspamd ve Roundcube birlikte kurulur.') }}</p>
            @unless ($isUser)<a href="{{ route('services.components') }}" wire:navigate class="np-btn np-btn-primary mt-2">{{ __('Bileşenler') }}</a>@endunless
        </div>
    @else
        @unless ($isUser)
            <section class="np-card grid gap-4 !p-5 text-[13px] sm:grid-cols-3 lg:grid-cols-6">
                @foreach (['postfix' => 'Postfix (SMTP)', 'dovecot' => 'Dovecot (IMAP/POP3)', 'rspamd' => 'Rspamd', 'valkey' => 'Valkey'] as $k => $l)
                    @php $on = ($status['services'][$k] ?? '') === 'active'; @endphp
                    <div><div class="np-muted">{{ $l }}</div><div class="mt-0.5 inline-flex items-center gap-1.5 font-semibold" style="color:{{ $on ? 'var(--success)' : 'var(--accent-text)' }}"><x-icon :name="$on ? 'check' : 'alert'" :size="14" />{{ $on ? __('Çalışıyor') : __('Durdu') }}</div></div>
                @endforeach
                <div><div class="np-muted">{{ __('Alan adı / e-posta hesabı') }}</div><div class="mt-0.5 font-mono font-semibold">{{ $status['domains'] ?? 0 }} / {{ $status['boxes'] ?? 0 }}</div></div>
                <div><div class="np-muted">{{ __('Sunucu adı') }}</div><div class="mt-0.5 truncate font-mono font-semibold" title="{{ $status['hostname'] ?? '' }}">{{ $status['hostname'] ?? '' }}</div></div>
            </section>
            <livewire:mail.relay wire:key="mail-relay" />
            <div wire:init="checkPtr">
                @foreach ($ptr ?? [] as $p)
                    <section class="np-card flex flex-col gap-3 !p-5 sm:flex-row sm:items-start" role="alert" style="border-color:var(--warning)">
                        <span class="shrink-0" style="color:var(--warning)"><x-icon name="alert" :size="22" /></span>
                        <div class="min-w-0 flex-1 text-sm">
                            @if ($p['ptr'] === '')
                                <p class="font-bold">{{ __(':ip adresinin ters DNS (PTR) kaydı yok', ['ip' => $p['ip']]) }}</p>
                            @elseif (! $p['forward'])
                                <p class="font-bold">{{ __(':ip adresinin ters DNS kaydı (:ptr) bu IP\'ye çözülmüyor', ['ip' => $p['ip'], 'ptr' => $p['ptr']]) }}</p>
                            @else
                                <p class="font-bold">{{ __(':ip adresinin ters DNS kaydı (:ptr) sunucu adıyla aynı değil', ['ip' => $p['ip'], 'ptr' => $p['ptr']]) }}</p>
                            @endif
                            <p class="mt-1 np-muted">
                                @if ($p['ptr'] === '' || ! $p['forward'])
                                    {{ __('E-posta bu IP\'den gönderiliyor. Gmail, Outlook ve Hotmail ters kaydı olmayan sunucuların iletilerini reddeder (450 4.7.25) ya da istenmeyenlere atar.') }}
                                @else
                                    {{ __('İletiler çoğu yere ulaşır ama bazı alıcılar sunucu adıyla eşleşmeyen ters kaydı şüpheli sayar.') }}
                                @endif
                                {{ __('Ters kaydı IP\'nin sahibi olan sunucu sağlayıcın ayarlar: sağlayıcının panelinden ya da destek talebiyle :ip → :host kaydını iste.', ['ip' => $p['ip'], 'host' => $p['hostname']]) }}
                            </p>
                        </div>
                        <div class="flex shrink-0 gap-2">
                            <a href="#dis-smtp" class="np-btn !h-9 text-[13px]">{{ __('Dış SMTP kullan') }}</a>
                            <a href="{{ route('dns.ptr') }}" wire:navigate class="np-btn !h-9 text-[13px]">{{ __('Ters DNS') }}</a>
                            <button type="button" wire:click="checkPtr(true)" wire:loading.attr="disabled" wire:target="checkPtr" class="np-btn !h-9 text-[13px]">{{ __('Yeniden denetle') }}</button>
                        </div>
                    </section>
                @endforeach
            </div>
            @if ($showQueue)
                <section class="np-card flex flex-col gap-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-lg font-bold">{{ __('Gönderim kuyruğu') }}</h2>
                        <div class="flex gap-2">
                            <button type="button" wire:click="queueAction('flush')" class="np-btn !h-9 text-[13px]">{{ __('Hepsini yeniden dene') }}</button>
                            @if ($queue)<button type="button" wire:click="$set('modal', 'qall')" class="np-btn !h-9 text-[13px]">{{ __('Kuyruğu boşalt') }}</button>@endif
                        </div>
                    </div>
                    @if (! $queue)
                        <p class="text-sm np-muted">{{ __('Kuyruk boş: bekleyen ileti yok.') }}</p>
                    @else
                        <div class="overflow-x-auto"><table class="np-table w-full text-[13px]">
                            <thead><tr><th>{{ __('Kimlik') }}</th><th>{{ __('Gönderen') }}</th><th>{{ __('Alıcı') }}</th><th>{{ __('Neden') }}</th><th></th></tr></thead>
                            <tbody>@foreach ($queue as $q)
                                <tr wire:key="q-{{ $q['id'] }}"><td class="font-mono">{{ $q['id'] }}</td><td class="font-mono">{{ $q['sender'] ?: '<>' }}</td><td class="font-mono">{{ implode(', ', array_slice($q['recipients'], 0, 3)) }}</td>
                                    <td class="max-w-[360px] np-muted">{{ \Illuminate\Support\Str::limit($q['reason'], 140) }}</td>
                                    <td class="text-right"><button type="button" wire:click="queueAction('delete', '{{ $q['id'] }}')" class="np-btn !h-8 !px-2.5 text-[12px]" aria-label="{{ __(':i iletisini sil', ['i' => $q['id']]) }}"><x-icon name="trash" :size="14" /></button></td></tr>
                            @endforeach</tbody>
                        </table></div>
                    @endif
                </section>
            @endif
        @endunless

        @if ($account === '')
            <div class="np-card py-12 text-center text-sm np-muted">{{ __('E-posta hesaplarını görmek için bir hesap seç.') }}</div>
        @else
            @if ($lim)
                <section class="np-card flex flex-wrap items-center gap-x-8 gap-y-3 !p-5 text-[13px]">
                    @if (! $lim['enabled'])<div class="w-full rounded-xl p-3" style="background:var(--warning-soft);color:var(--text)">{{ __('Bu hesapta e-posta kapalı: e-posta hesapları ileti almaya devam eder ama giriş yapılamaz, gönderilemez.') }}</div>@endif
                    <div><div class="np-muted">{{ __('E-posta hesapları') }}</div><div class="font-mono font-semibold">{{ $used['boxes'] }} / {{ $limTxt($lim['boxes']) }}</div></div>
                    <div><div class="np-muted">{{ __('Yönlendirmeler') }}</div><div class="font-mono font-semibold">{{ $used['aliases'] }} / {{ $limTxt($lim['aliases']) }}</div></div>
                    <div><div class="np-muted">{{ __('Hesap başına en çok') }}</div><div class="font-mono font-semibold">{{ (int) $lim['box_mb'] < 0 ? __('sınırsız') : $mb($lim['box_mb']) }}</div></div>
                    <div><div class="np-muted">{{ __('Saatlik gönderim (hesap başına)') }}</div><div class="font-mono font-semibold">{{ $limTxt($lim['send_hour']) }}</div></div>
                    <div class="ml-auto flex gap-2">
                        <button type="button" wire:click="open('alias')" class="np-btn inline-flex items-center gap-2" @disabled($aliasFull || ! $lim['enabled'])><x-icon name="send" :size="16" />{{ __('Yönlendirme ekle') }}</button>
                        <button type="button" wire:click="open('box')" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled($boxFull || ! $lim['enabled'])><x-icon name="plus" :size="16" />{{ __('E-posta hesabı ekle') }}</button>
                    </div>
                    @if ($boxFull)<p class="w-full text-[12px] np-muted">{{ __('E-posta hesabı sınırı dolu. Daha fazlası için paket gerekiyor.') }}</p>@endif
                </section>
            @endif

            @if ($extResult)
                <section class="np-card flex flex-col gap-2 text-[13px]" role="status" style="border-color:var(--warning)">
                    <p class="font-semibold">{{ __(':d için alan adı firmanın panelinde şu kayıtları yap:', ['d' => $extResult['domain']]) }}</p>
                    <div class="overflow-x-auto"><table class="np-table w-full font-mono text-[12px]"><tbody>@foreach ($extResult['records'] as $rr)<tr><td>{{ $rr['name'] }}</td><td>{{ $rr['type'] }}</td><td class="break-all">{{ $rr['value'] }}</td></tr>@endforeach</tbody></table></div>
                    <button type="button" wire:click="$set('extResult', null)" class="np-btn !h-9 self-start text-[13px]">{{ __('Tamam') }}</button>
                </section>
            @endif
            @foreach ($domains as $dn)
                @php $d = $byDomain[$dn] ?? null; $x = collect($mail['external'] ?? [])->firstWhere('domain', $dn); @endphp
                <section wire:key="md-{{ $dn }}" class="np-card flex flex-col gap-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="truncate text-lg font-bold">{{ $dn }}</h2>
                            @if ($x)
                                <p class="mt-0.5 flex flex-wrap items-center gap-2 text-[12px] np-muted"><span class="np-badge np-badge-ok">{{ \App\Livewire\Mail\Index::providerName($x['provider']) }}</span>
                                    {{ __('Bu alan adının e-posta kutuları dışarıda (:p). Gelen e-posta oraya gider; bu sunucudaki sitelerin gönderdikleri de.', ['p' => \App\Livewire\Mail\Index::providerName($x['provider'])]) }}</p>
                            @elseif ($d)
                                <div class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[12px] np-muted">
                                    <a href="https://mail.{{ $dn }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-semibold hover:underline" style="color:var(--accent-text)"><x-icon name="external" :size="13" />{{ __('Webmail') }}: mail.{{ $dn }}</a>
                                    @if ($d['cert']['ok'])<span class="inline-flex items-center gap-1" style="color:var(--success)"><x-icon name="check" :size="13" />{{ __('SSL :t tarihine kadar', ['t' => \Illuminate\Support\Carbon::parse($d['cert']['not_after'])->translatedFormat('j M Y')]) }}</span>
                                    @else<span class="inline-flex items-center gap-1" style="color:var(--warning)"><x-icon name="alert" :size="13" />{{ __('mail.:d için SSL henüz yok', ['d' => $dn]) }}</span>
                                        <button type="button" wire:click="issueCert('{{ $dn }}')" class="font-semibold underline" wire:loading.attr="disabled" wire:target="issueCert('{{ $dn }}')">{{ __('Şimdi al') }}</button>@endif
                                </div>
                            @else
                                <p class="mt-0.5 text-[12px] np-muted">{{ __('Bu alan adında henüz e-posta yok. İlk e-posta hesabı ya da yönlendirmeyle açılır (DKIM ve DNS kayıtları kendiliğinden eklenir).') }}</p>
                            @endif
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @if ($d)<button type="button" wire:click="open('info', '{{ $dn }}', '{{ $dn }}')" class="np-btn !h-9 inline-flex items-center gap-1.5 text-[13px]"><x-icon name="info" :size="15" />{{ __('Bağlantı ve DNS') }}</button>@endif
                            @if ($d && $d['boxes'])<button type="button" wire:click="open('catchall', '{{ $dn }}', '{{ $dn }}')" class="np-btn !h-9 text-[13px]" title="{{ __('Bu alan adında olmayan adreslere gelen e-postalar') }}">{{ ($d['catch_all'] ?? '') ? __('Catch-all: :a', ['a' => $d['catch_all']]) : __('Catch-all') }}</button>@endif
                            @if ($x)
                                <button type="button" wire:click="open('external', '{{ $dn }}', '{{ $dn }}')" class="np-btn !h-9 text-[13px]">{{ __('Sağlayıcıyı değiştir') }}</button>
                                <button type="button" wire:click="open('internal', '{{ $dn }}', '{{ $dn }}')" class="np-btn !h-9 text-[13px]">{{ __('Sunucunun e-postasını kullan') }}</button>
                            @else
                            @if (! $d || (! $d['boxes'] && ! $d['aliases']))<button type="button" wire:click="open('external', '{{ $dn }}', '{{ $dn }}')" class="np-btn !h-9 text-[13px]" title="{{ __('Kutular Google Workspace, Microsoft 365 ya da başka bir sağlayıcıda olsun') }}">{{ __('Google / Microsoft kullan') }}</button>@endif
                            <button type="button" wire:click="open('box', '', '{{ $dn }}')" class="np-btn !h-9 inline-flex items-center gap-1.5 text-[13px]" @disabled($boxFull || ! ($lim['enabled'] ?? true))><x-icon name="plus" :size="15" />{{ __('E-posta hesabı') }}</button>
                            @if ($d && ! $d['boxes'] && ! $d['aliases'])<button type="button" wire:click="open('disable', '{{ $dn }}')" class="np-btn !h-9 text-[13px]">{{ __('E-postayı kapat') }}</button>@endif
                            @endif
                        </div>
                    </div>
                    @if ($x && ! $x['dns_local'])
                        <div class="rounded-xl p-3.5 text-[13px]" style="background:var(--warning-soft)">
                            <p class="font-semibold">{{ __('Alan adının DNS\'i bu sunucuda değil. Alan adı firmanın panelinde şu kayıtları yap (eski MX kayıtlarını sil):') }}</p>
                            <div class="mt-2 overflow-x-auto"><table class="np-table w-full font-mono text-[12px]"><tbody>@foreach ($x['records'] as $rr)<tr><td>{{ $rr['name'] }}</td><td>{{ $rr['type'] }}</td><td class="break-all">{{ $rr['value'] }}</td></tr>@endforeach</tbody></table></div>
                        </div>
                    @endif
                    @if ($d && ! ($d['mx_ok'] ?? true))<div class="flex items-start gap-2 rounded-xl p-3 text-[13px]" role="alert" style="background:var(--warning-soft);color:var(--text)"><span style="color:var(--warning)"><x-icon name="alert" :size="16" /></span><span>{{ __('Alan adının MX kaydı başka bir sunucuyu gösteriyor (:mx); e-postalar buraya gelmez. Buraya almak için MX kaydını mail.:d yap.', ['mx' => implode(', ', $d['mx']), 'd' => $dn]) }}</span></div>@endif
                    @if ($d && $d['cert']['error'] && ! $d['cert']['ok'])<p class="text-[12px] np-muted">{{ __('Son deneme: :e', ['e' => \Illuminate\Support\Str::limit($d['cert']['error'], 200)]) }} {{ __('mail.:d adının DNS\'te bu sunucuyu göstermesi gerekir.', ['d' => $dn]) }}</p>@endif
                    @if ($d && $d['boxes'])
                        <div class="overflow-x-auto"><table class="np-table w-full text-sm">
                            <thead><tr><th>{{ __('Adres') }}</th><th class="w-[260px]">{{ __('Kullanım') }}</th><th>{{ __('Son 1 saatte gönderilen') }}</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($d['boxes'] as $b)
                                    @php $q = (int) $b['quota_mb']; $pct = $q > 0 ? min(100, round($b['used_kb'] / 1024 / $q * 100)) : 0; @endphp
                                    <tr wire:key="b-{{ $b['address'] }}">
                                        <td><div class="font-mono font-semibold">{{ $b['address'] }}</div>@if ($b['disabled'])<span class="text-[12px] font-semibold" style="color:var(--warning)">{{ __('kapalı: giriş yapılamaz') }}</span>@endif
                                            @if ($b['auto_reply']['enabled'] ?? false)<div class="text-[12px]" style="color:var(--info)">{{ __('otomatik yanıt açık') }}</div>@endif
                                            @if (($b['block'] ?? []) || ($b['allow'] ?? []) || ($b['spam_action'] ?? '') !== '')<div class="text-[12px] np-muted">{{ __('filtre: :a izinli, :b engelli · spam: :s', ['a' => count($b['allow'] ?? []), 'b' => count($b['block'] ?? []), 's' => match ($b['spam_action'] ?? '') { 'inbox' => __('gelen kutusu'), 'delete' => __('silinir'), default => __('Önemsiz klasörü') }]) }}</div>@endif
                                            @if ($b['forward'] ?? [])<div class="text-[12px] np-muted">{{ ($b['keep_copy'] ?? false) ? __('kopyası iletiliyor: :t', ['t' => implode(', ', $b['forward'])]) : __('yalnızca iletiliyor: :t', ['t' => implode(', ', $b['forward'])]) }}</div>@endif</td>
                                        <td>
                                            <div class="flex items-center justify-between gap-2 text-[12px]"><span class="font-mono">{{ $b['used_kb'] >= 1024 ? $num($b['used_kb'] / 1024, 1).' MB' : $b['used_kb'].' KB' }} / {{ $mb($q) }}</span><span class="np-muted">{{ __(':n ileti', ['n' => $b['messages']]) }}</span></div>
                                            @if ($q > 0)<div class="mt-1 h-1.5 overflow-hidden rounded-full" style="background:var(--track)" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('Kota kullanımı') }}"><div class="h-full rounded-full" style="width:{{ $pct }}%;background:{{ $pct >= 90 ? 'var(--accent)' : ($pct >= 75 ? 'var(--warning)' : 'var(--chart-ram)') }}"></div></div>@endif
                                        </td>
                                        <td class="font-mono">{{ $b['sent_hour'] }}@if ($lim && (int) $lim['send_hour'] >= 0)<span class="np-muted"> / {{ $lim['send_hour'] }}</span>@endif</td>
                                        <td class="text-right"><div class="inline-flex gap-1.5">
                                            @unless ($b['disabled'])<a href="{{ $webmailRoute($b['address']) }}" target="_blank" rel="noopener" class="np-btn !h-8 !px-2.5 inline-flex items-center gap-1 text-[12px]" title="{{ __('Parola sormadan webmail\'e gir') }}"><x-icon name="external" :size="13" />{{ __('Webmail') }}</a>@endunless
                                            <button type="button" wire:click="open('forward', '{{ $b['address'] }}')" class="np-btn !h-8 !px-2.5 text-[12px]">{{ __('Yönlendir') }}</button>
                                            <button type="button" wire:click="open('auto', '{{ $b['address'] }}')" class="np-btn !h-8 !px-2.5 whitespace-nowrap text-[12px]">{{ __('Otomatik yanıt') }}</button>
                                            <button type="button" wire:click="open('filters', '{{ $b['address'] }}')" class="np-btn !h-8 !px-2.5 text-[12px]">{{ __('Filtreler') }}</button>
                                            <button type="button" wire:click="open('password', '{{ $b['address'] }}')" class="np-btn !h-8 !px-2.5 text-[12px]">{{ __('Parola') }}</button>
                                            <button type="button" wire:click="open('quota', '{{ $b['address'] }}')" class="np-btn !h-8 !px-2.5 text-[12px]">{{ __('Kota') }}</button>
                                            <button type="button" wire:click="toggleBox('{{ $b['address'] }}')" class="np-btn !h-8 !w-8 !p-0 inline-flex items-center justify-center" aria-label="{{ $b['disabled'] ? __(':a aç', ['a' => $b['address']]) : __(':a kapat', ['a' => $b['address']]) }}" title="{{ $b['disabled'] ? __('Aç') : __('Kapat') }}"><x-icon :name="$b['disabled'] ? 'play' : 'pause'" :size="14" /></button>
                                            <button type="button" wire:click="open('delete', '{{ $b['address'] }}')" class="np-btn !h-8 !w-8 !p-0 inline-flex items-center justify-center" aria-label="{{ __(':a sil', ['a' => $b['address']]) }}" title="{{ __('Sil') }}"><x-icon name="trash" :size="14" /></button>
                                        </div></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div>
                    @endif
                    @if ($d && $d['aliases'])
                        <div>
                            <h3 class="mb-2 text-[13px] font-semibold np-muted">{{ __('Yönlendirmeler') }}</h3>
                            <div class="flex flex-col gap-2">
                                @foreach ($d['aliases'] as $al)
                                    <div wire:key="al-{{ $al['address'] }}" class="flex flex-wrap items-center gap-3 rounded-xl px-3.5 py-2.5" style="background:var(--surface-2)">
                                        <span class="font-mono text-sm font-semibold">{{ $al['address'] }}</span><span class="np-muted">→</span>
                                        <span class="min-w-0 flex-1 truncate font-mono text-[13px]">{{ implode(', ', $al['to']) }}</span>
                                        <button type="button" wire:click="open('alias', '{{ $al['address'] }}')" class="np-btn !h-8 !px-2.5 text-[12px]">{{ __('Düzenle') }}</button>
                                        <button type="button" wire:click="open('aliasdel', '{{ $al['address'] }}')" class="np-btn !h-8 !w-8 !p-0 inline-flex items-center justify-center" aria-label="{{ __(':a sil', ['a' => $al['address']]) }}"><x-icon name="trash" :size="14" /></button>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </section>
            @endforeach
        @endif
    @endif

    {{-- modallar --}}
    @if ($shown)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[12vh]" style="background:var(--scrim)" wire:key="ms-shown">
            <div role="dialog" aria-modal="true" aria-labelledby="ms-t" class="np-rise flex w-full max-w-[520px] flex-col gap-4 rounded-3xl border p-7" style="{{ $mstyle }}" x-data x-trap.noscroll="true">
                <h2 id="ms-t" class="text-xl font-bold">{{ __(':a hazır', ['a' => $shown['address']]) }}</h2>
                <p class="text-sm np-muted">{{ __('Parola yalnızca şimdi gösterilir; panelde saklanmaz.') }}</p>
                <x-copy-field label="E-posta adresi" :value="$shown['address']" />
                <x-copy-field label="Parola" :value="$shown['password']" />
                <div class="grid gap-3 text-[13px] sm:grid-cols-2">
                    <div class="rounded-xl p-3" style="background:var(--surface-2)"><div class="np-muted">{{ __('Gelen (IMAP)') }}</div><div class="font-mono">{{ $shown['host'] }} · 993 SSL</div></div>
                    <div class="rounded-xl p-3" style="background:var(--surface-2)"><div class="np-muted">{{ __('Giden (SMTP)') }}</div><div class="font-mono">{{ $shown['host'] }} · 465 SSL</div></div>
                </div>
                <p class="text-[12px] np-muted">{{ __('Webmail: https://:h — kullanıcı adı tam e-posta adresidir.', ['h' => $shown['host']]) }}</p>
                <div class="flex justify-end"><button type="button" wire:click="closeShown" class="np-btn np-btn-primary">{{ __('Tamam') }}</button></div>
            </div>
        </div>
    @elseif ($modal)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[12vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-{{ $modal }}">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="mm-t" class="np-rise flex max-h-[86vh] w-full max-w-[540px] flex-col gap-4 overflow-y-auto rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                @switch($modal)
                    @case('box')
                        <h2 id="mm-t" class="text-xl font-bold">{{ __('E-posta hesabı ekle') }}</h2>
                        <div class="flex flex-col gap-1.5">
                            <label for="mm-l" class="text-[13px] font-semibold">{{ __('Adres') }}</label>
                            <div class="flex items-center gap-2">
                                <input id="mm-l" wire:model="mLocal" class="np-input min-w-0 flex-1 font-mono" placeholder="info" autocomplete="off" spellcheck="false" required autofocus>
                                <span class="np-muted">@</span>
                                <select wire:model="mDomain" class="np-input max-w-[220px] font-mono" aria-label="{{ __('Alan adı') }}">@foreach ($domains as $dn)<option value="{{ $dn }}">{{ $dn }}</option>@endforeach</select>
                            </div>
                        </div>
                        @include('livewire.mail.partials.password')
                        @include('livewire.mail.partials.quota')
                        @break
                    @case('password')
                        <h2 id="mm-t" class="text-xl font-bold">{{ __(':a için yeni parola', ['a' => $target]) }}</h2>
                        @include('livewire.mail.partials.password')
                        <p class="text-[12px] np-muted">{{ __('Açık oturumlar (telefon, Outlook, webmail) kapanır; yeni parolayla girilmeli.') }}</p>
                        @break
                    @case('external')
                        <h2 id="mm-t" class="text-xl font-bold">{{ __(':d e-postası başka bir sağlayıcıda', ['d' => $target]) }}</h2>
                        <p class="text-[13px] np-muted">{{ __('Kutular sağlayıcıda olur; bu sunucuda bu alan adı için kutu açılmaz. Alan adının DNS\'i bu sunucudaysa MX ve SPF kayıtları kendiliğinden güncellenir.') }}</p>
                        <fieldset class="grid gap-2 sm:grid-cols-3">
                            <legend class="sr-only">{{ __('Sağlayıcı') }}</legend>
                            @foreach (['google' => 'Google Workspace', 'microsoft' => 'Microsoft 365', 'other' => __('Başka sağlayıcı')] as $k => $l)
                                <label class="flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2.5 text-sm font-semibold" style="border-color:{{ $mProvider === $k ? 'var(--accent)' : 'var(--border)' }}"><input type="radio" wire:model.live="mProvider" value="{{ $k }}">{{ $l }}</label>
                            @endforeach
                        </fieldset>
                        @if ($mProvider === 'google')
                            <p class="rounded-xl px-3.5 py-2.5 text-[13px]" style="background:var(--info-soft)">{{ __('MX kaydı smtp.google.com olur, SPF\'e include:_spf.google.com eklenir. Google Workspace yönetim panelinde alan adını doğrula ve Gmail → E-posta kimlik doğrulama (DKIM) bölümünden anahtar oluşturup verdiği TXT kaydını DNS\'e ekle.') }}</p>
                        @else
                            <div class="flex flex-col gap-1.5">
                                <label for="mm-mx" class="text-[13px] font-semibold">{{ __('MX kayıtları') }} <span class="font-normal np-muted">{{ __('(her satıra bir tane: öncelik ve sunucu)') }}</span></label>
                                <textarea id="mm-mx" wire:model="mMx" rows="3" class="np-input font-mono text-[13px]" spellcheck="false" placeholder="10 mx1.saglayici.com"></textarea>
                                <p class="text-[12px] np-muted">{{ $mProvider === 'microsoft' ? __('Microsoft 365 yönetim merkezi → Ayarlar → Alan adları → DNS kayıtları\'ndaki MX değerini yaz; önerilen değer çoğu kiracıda doğrudur. SPF\'e include:spf.protection.outlook.com ve autodiscover kaydı eklenir. DKIM\'i Microsoft Defender portalından aç ve verdiği iki CNAME kaydını DNS\'e ekle.') : __('Sağlayıcının verdiği MX kayıtları (ör. Zoho, Yandex).') }}</p>
                            </div>
                            @if ($mProvider === 'other')
                                <div class="flex flex-col gap-1.5"><label for="mm-spf" class="text-[13px] font-semibold">{{ __('SPF eklentisi') }} <span class="font-normal np-muted">{{ __('(isteğe bağlı)') }}</span></label>
                                    <input id="mm-spf" wire:model="mSpf" class="np-input font-mono text-[13px]" placeholder="include:zoho.eu" spellcheck="false"></div>
                            @endif
                        @endif
                        @break
                    @case('internal')
                        <h2 id="mm-t" class="text-xl font-bold">{{ __(':d yeniden bu sunucunun e-postasını kullansın mı?', ['d' => $target]) }}</h2>
                        <p class="text-sm np-muted">{{ __('MX kaydı yeniden mail.:d olur ve sağlayıcının SPF eklentisi çıkarılır. Gelen e-postalar artık bu sunucuya gelir; sağlayıcıdaki iletileri önce taşı. Sonra burada e-posta hesaplarını açabilirsin.', ['d' => $target]) }}</p>
                        @break
                    @case('quota')
                        <h2 id="mm-t" class="text-xl font-bold">{{ __(':a kotası', ['a' => $target]) }}</h2>
                        @include('livewire.mail.partials.quota')
                        @break
                    @case('delete')
                        <h2 id="mm-t" class="text-xl font-bold">{{ __(':a silinsin mi?', ['a' => $target]) }}</h2>
                        <p class="text-sm np-muted">{{ __('E-posta hesabı ve içindeki iletiler kaldırılır; iletiler 30 gün karantinada tutulur, sunucu yöneticisi geri yükleyebilir.') }}</p>
                        @break
                    @case('alias')
                        <h2 id="mm-t" class="text-xl font-bold">{{ $target ? __('Yönlendirmeyi düzenle') : __('Yönlendirme ekle') }}</h2>
                        <div class="flex flex-col gap-1.5">
                            <label for="mm-al" class="text-[13px] font-semibold">{{ __('Gelen adres') }}</label>
                            <div class="flex items-center gap-2">
                                <input id="mm-al" wire:model="mLocal" class="np-input min-w-0 flex-1 font-mono" placeholder="satis" autocomplete="off" spellcheck="false" required @readonly($target)>
                                <span class="np-muted">@</span>
                                <select wire:model="mDomain" class="np-input max-w-[220px] font-mono" aria-label="{{ __('Alan adı') }}" @disabled($target)>@foreach ($domains as $dn)<option value="{{ $dn }}">{{ $dn }}</option>@endforeach</select>
                            </div>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="mm-to" class="text-[13px] font-semibold">{{ __('Hedef adresler') }}</label>
                            <textarea id="mm-to" wire:model="mTo" rows="4" class="np-input !h-auto py-2.5 font-mono text-[13px]" placeholder="ali@ornek.com&#10;veli@gmail.com"></textarea>
                            <p class="text-[12px] np-muted">{{ __('Her satıra bir adres (en fazla 20). Bu sunucudaki e-posta hesapları ya da dış adresler olabilir.') }}</p>
                        </div>
                        @break
                    @case('forward')
                        <h2 id="mm-t" class="text-xl font-bold">{{ __(':a yönlendirmesi', ['a' => $target]) }}</h2>
                        <div class="flex flex-col gap-1.5">
                            <label for="mm-fw" class="text-[13px] font-semibold">{{ __('Gelen e-postaları şu adreslere de ilet') }}</label>
                            <textarea id="mm-fw" wire:model="mTo" rows="3" class="np-input !h-auto py-2.5 font-mono text-[13px]" placeholder="ali@gmail.com"></textarea>
                            <p class="text-[12px] np-muted">{{ __('Her satıra bir adres (en fazla 10). Boş bırakıp kaydedersen yönlendirme kalkar.') }}</p>
                        </div>
                        <label class="flex items-start gap-3 text-sm"><input type="checkbox" wire:model="mKeep" class="mt-0.5 h-4 w-4"><span>{{ __('Bu hesapta da bir kopyası kalsın') }}<span class="block text-[12px] np-muted">{{ __('Kapalıysa e-postalar yalnızca iletilir, bu hesaba düşmez.') }}</span></span></label>
                        @break
                    @case('auto')
                        <h2 id="mm-t" class="text-xl font-bold">{{ __(':a otomatik yanıtı', ['a' => $target]) }}</h2>
                        <label class="flex items-start gap-3 text-sm"><input type="checkbox" wire:model.live="mAutoOn" class="mt-0.5 h-4 w-4"><span>{{ __('Gelen e-postalara otomatik yanıt gönder') }}<span class="block text-[12px] np-muted">{{ __('Tatil, izin ya da "mesajın alındı" bildirimi için. Spam, toplu e-posta ve otomatik iletilere yanıt gönderilmez.') }}</span></span></label>
                        <div class="flex flex-col gap-1.5">
                            <label for="mm-sub" class="text-[13px] font-semibold">{{ __('Konu') }}</label>
                            <input id="mm-sub" wire:model="mSubject" maxlength="200" class="np-input" @disabled(! $mAutoOn)>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="mm-body" class="text-[13px] font-semibold">{{ __('Mesaj') }}</label>
                            <textarea id="mm-body" wire:model="mBody" rows="5" maxlength="4000" class="np-input !h-auto py-2.5 text-[13px]" placeholder="{{ __('Merhaba, 2 Ocak tarihine kadar izindeyim. Acil durumlarda destek@… adresine yazabilirsiniz.') }}" @disabled(! $mAutoOn)></textarea>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div class="flex flex-col gap-1.5"><label for="mm-from" class="text-[13px] font-semibold">{{ __('Başlangıç') }}</label><input id="mm-from" type="date" wire:model="mFrom" class="np-input" @disabled(! $mAutoOn)></div>
                            <div class="flex flex-col gap-1.5"><label for="mm-until" class="text-[13px] font-semibold">{{ __('Bitiş') }}</label><input id="mm-until" type="date" wire:model="mUntil" class="np-input" @disabled(! $mAutoOn)></div>
                            <div class="flex flex-col gap-1.5"><label for="mm-days" class="text-[13px] font-semibold">{{ __('Aynı kişiye') }}</label>
                                <select id="mm-days" wire:model="mDays" class="np-input" @disabled(! $mAutoOn)>@foreach ([1 => __('günde bir'), 3 => __('3 günde bir'), 7 => __('haftada bir')] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                        </div>
                        <p class="text-[12px] np-muted">{{ __('Tarihleri boş bırakırsan kapatana kadar geçerli olur.') }}</p>
                        @break
                    @case('filters')
                        <h2 id="mm-t" class="text-xl font-bold">{{ __(':a filtreleri', ['a' => $target]) }}</h2>
                        <fieldset class="flex flex-col gap-2">
                            <legend class="mb-1 text-[13px] font-semibold">{{ __('Spam sayılan e-postalar') }}</legend>
                            @foreach (['junk' => [__('Önemsiz (Junk) klasörüne taşı'), __('Önerilen; yanlışlıkla spam sayılanları oradan bulabilirsin.')], 'inbox' => [__('Gelen kutusuna bırak'), __('Konu başlığında spam işareti olur; filtreyi e-posta programın yapar.')], 'delete' => [__('Sil'), __('Geri alınamaz; yanlışlıkla spam sayılan e-postalar da kaybolur.')]] as $k => [$l, $h])
                                <label class="flex items-start gap-3 text-sm"><input type="radio" wire:model="mSpam" value="{{ $k }}" class="mt-0.5 h-4 w-4"><span>{{ $l }}<span class="block text-[12px] np-muted">{{ $h }}</span></span></label>
                            @endforeach
                        </fieldset>
                        <div class="flex flex-col gap-1.5">
                            <label for="mm-allow" class="text-[13px] font-semibold">{{ __('Her zaman kabul et') }}</label>
                            <textarea id="mm-allow" wire:model="mAllow" rows="3" class="np-input !h-auto py-2.5 font-mono text-[13px]" placeholder="patron@ornek.com&#10;@tedarikci.com"></textarea>
                            <p class="text-[12px] np-muted">{{ __('Bu göndericilerin e-postaları spam sayılmaz. Adres ya da @alanadı, her satıra bir tane.') }}</p>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="mm-block" class="text-[13px] font-semibold">{{ __('Engelle') }}</label>
                            <textarea id="mm-block" wire:model="mBlock" rows="3" class="np-input !h-auto py-2.5 font-mono text-[13px]" placeholder="reklam@ornek.com&#10;@istenmeyen.com"></textarea>
                            <p class="text-[12px] np-muted">{{ __('Bu göndericilerin e-postaları sessizce silinir (gönderene bildirim gitmez).') }}</p>
                        </div>
                        @break
                    @case('catchall')
                        @php $cd = $byDomain[$target] ?? []; @endphp
                        <h2 id="mm-t" class="text-xl font-bold">{{ __(':d catch-all', ['d' => $target]) }}</h2>
                        <p class="text-sm np-muted">{{ __('Bu alan adında olmayan bir adrese (ör. yazim-hatasi@:d) gelen e-postalar seçtiğin e-posta hesabına düşer. Kapalıyken geri gönderilir. Açık olması daha çok spam almana yol açabilir.', ['d' => $target]) }}</p>
                        <div class="flex flex-col gap-1.5">
                            <label for="mm-catch" class="text-[13px] font-semibold">{{ __('Hedef e-posta hesabı') }}</label>
                            <select id="mm-catch" wire:model="mCatch" class="np-input font-mono">
                                <option value="">{{ __('Kapalı') }}</option>
                                @foreach ($cd['boxes'] ?? [] as $cb)<option value="{{ $cb['address'] }}">{{ $cb['address'] }}</option>@endforeach
                            </select>
                        </div>
                        @break
                    @case('aliasdel')
                        <h2 id="mm-t" class="text-xl font-bold">{{ __(':a yönlendirmesi silinsin mi?', ['a' => $target]) }}</h2>
                        <p class="text-sm np-muted">{{ __('Bu adrese gelen e-postalar artık iletilmez ve geri döner.') }}</p>
                        @break
                    @case('disable')
                        <h2 id="mm-t" class="text-xl font-bold">{{ __(':d için e-posta kapatılsın mı?', ['d' => $target]) }}</h2>
                        <p class="text-sm np-muted">{{ __('DKIM anahtarı ve mail.:d sertifikası silinir. DNS kayıtları (MX, DKIM) olduğu gibi kalır; gerekirse DNS sayfasından kaldır.', ['d' => $target]) }}</p>
                        @break
                    @case('qall')
                        <h2 id="mm-t" class="text-xl font-bold">{{ __('Kuyruk boşaltılsın mı?') }}</h2>
                        <p class="text-sm np-muted">{{ __('Bekleyen tüm iletiler silinir ve gönderilmez. Geri alınamaz.') }}</p>
                        @break
                    @case('info')
                        @php $d = $byDomain[$target] ?? null; $ip = request()->server('SERVER_ADDR'); @endphp
                        <h2 id="mm-t" class="text-xl font-bold">{{ __(':d bağlantı ve DNS', ['d' => $target]) }}</h2>
                        <div class="grid gap-2 text-[13px] sm:grid-cols-2">
                            @foreach ([[__('Gelen (IMAP)'), '993', 'SSL/TLS'], [__('Gelen (POP3)'), '995', 'SSL/TLS'], [__('Giden (SMTP)'), '465', 'SSL/TLS'], [__('Giden (SMTP, alternatif)'), '587', 'STARTTLS']] as [$l, $p, $t])
                                <div class="rounded-xl p-3" style="background:var(--surface-2)"><div class="np-muted">{{ $l }}</div><div class="font-mono">mail.{{ $target }} · {{ $p }} · {{ $t }}</div></div>
                            @endforeach
                        </div>
                        <p class="text-[12px] np-muted">{{ __('Kullanıcı adı tam e-posta adresidir; giden sunucuda da kimlik doğrulama açık olmalı.') }}</p>
                        <p class="text-[12px] np-muted">{{ __('Outlook ve Thunderbird bu ayarları e-posta adresinden kendileri bulur (otomatik ayar kayıtları DNS\'e eklendi). iPhone / iPad için kutunun ayar dosyasını indirip aç:') }}</p>
                        @if ($d && $d['boxes'])<div class="flex flex-wrap gap-1.5">@foreach ($d['boxes'] as $pb)<a href="{{ $profileRoute($pb['address']) }}" class="np-btn !h-8 !px-2.5 text-[12px] font-mono">{{ $pb['address'] }}</a>@endforeach</div>@endif
                        <h3 class="mt-2 text-[13px] font-semibold">{{ __('DNS kayıtları') }}</h3>
                        <p class="text-[12px] np-muted">{{ __('Alan adının DNS\'i bu sunucudaysa kayıtlar kendiliğinden eklendi. Başka yerdeyse (ör. alan adı firması) şunları ekle:') }}</p>
                        <x-copy-field label="MX (@)" :value="'10 mail.'.$target.'.'" />
                        <x-copy-field label="A (mail)" :value="$ip ?: __('sunucunun IP adresi')" />
                        <x-copy-field label="TXT (@) — SPF" value="v=spf1 a mx ~all" />
                        @if ($d)<x-copy-field :label="'TXT ('.$d['dkim_record']['name'].') — DKIM'" :value="$d['dkim_record']['value']" />@endif
                        <x-copy-field :label="'TXT (_dmarc) — DMARC'" value="v=DMARC1; p=none" />
                        <x-copy-field label="CNAME (autoconfig, autodiscover)" :value="'mail.'.$target.'.'" />
                        <x-copy-field label="SRV (_imaps._tcp)" :value="'0 1 993 mail.'.$target.'.'" />
                        <x-copy-field label="SRV (_submissions._tcp)" :value="'0 1 465 mail.'.$target.'.'" />
                        <x-copy-field label="SRV (_autodiscover._tcp)" :value="'0 0 443 mail.'.$target.'.'" />
                        @break
                @endswitch
                {!! $err('modal') !!}
                <div class="flex justify-end gap-2.5">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ $modal === 'info' ? __('Kapat') : __('Vazgeç') }}</button>
                    @if ($modal === 'qall')
                        <button type="button" wire:click="queueAction('delete_all')" x-on:click="$wire.set('modal', null)" class="np-btn np-btn-primary">{{ __('Boşalt') }}</button>
                    @elseif ($modal !== 'info')
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ match ($modal) { 'delete', 'aliasdel' => __('Sil'), 'disable' => __('Kapat'), 'box' => __('Webmail\'i aç'), 'internal' => __('Sunucunun e-postasına dön'), default => __('Kaydet') } }}</button>
                    @endif
                </div>
            </form>
        </div>
    @endif
</div>
