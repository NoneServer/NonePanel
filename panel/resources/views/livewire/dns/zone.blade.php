@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $help = [
        'A' => [__('Alan adının ya da alt adın IPv4 adresi.'), '203.0.113.10'],
        'AAAA' => [__('IPv6 adresi.'), '2001:db8::10'],
        'CNAME' => [__('Bu ad başka bir adın takma adı olur (ör. www → alan adı). Aynı adda başka kayıt olamaz.'), 'ornek.com.'],
        'MX' => [__('E-postayı hangi sunucunun alacağı: "öncelik sunucu". Küçük sayı önce denenir.'), "10 mail.ornek.com.\n20 yedek-mail.ornek.com."],
        'TXT' => [__('Serbest metin: SPF, DKIM, DMARC, alan adı doğrulama kodları. Her satır ayrı bir TXT kaydı.'), 'v=spf1 a mx ~all'],
        'SRV' => [__('Bir hizmetin sunucusu: "öncelik ağırlık port hedef". Ad, hizmet ve protokolü içerir (ör. _sip._tcp).'), '10 5 5060 sip.ornek.com.'],
        'CAA' => [__('Bu alan adına hangi kuruluşların SSL sertifikası verebileceği: "bayrak etiket değer".'), '0 issue letsencrypt.org'],
        'NS' => [__('Bir alt alan adını başka DNS sunucularına devretmek için (alan adının kendi NS kayıtları Nameserver ayarlarından).'), "ns1.baska-firma.com.\nns2.baska-firma.com."],
    ];
    $chk = $check;
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div class="min-w-0">
            <a href="{{ \App\Support\Panel::isUser() ? route('u.dns') : route('dns.zones') }}" wire:navigate class="inline-flex items-center gap-1 text-[13px] np-muted"><span class="inline-block rotate-90"><x-icon name="chevron" :size="14" /></span>{{ __('DNS bölgeleri') }}</a>
            <h1 class="mt-1 break-all text-[30px] font-bold tracking-[-0.6px]">{{ $zone }}</h1>
            @if ($data)<p class="mt-1 text-[14px] np-muted">@if ($data['account'] && ! \App\Support\Panel::isUser()){{ __('Hesap') }}: {{ $data['account'] }} · @endif{{ __('seri') }} <span class="font-mono">{{ $data['serial'] }}</span> · {{ __(':n kayıt kümesi', ['n' => count($data['rrsets'])]) }}</p>@endif
        </div>
        @if ($data)
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="open('presets')" class="np-btn inline-flex items-center gap-2"><x-icon name="box" :size="16" />{{ __('Hazır kayıtlar') }}</button>
                <button type="button" wire:click="open('record')" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="plus" :size="18" />{{ __('Kayıt ekle') }}</button>
            </div>
        @endif
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if ($data)
      @if ($cfz = $data['cloudflare'] ?? null)
        <section class="np-card flex flex-wrap items-start gap-3 !py-4" style="border-color:{{ $cfz['status'] === 'active' ? 'var(--border)' : 'var(--warning)' }}">
            <span style="color:{{ $cfz['status'] === 'active' ? 'var(--success)' : 'var(--warning)' }}"><x-icon name="globe" :size="18" /></span>
            <div class="min-w-0 flex-1 text-sm">
                <div class="font-semibold">{{ $cfz['status'] === 'active' ? __('Bu bölge Cloudflare\'e eşitleniyor ve Cloudflare etkin') : __('Bu bölge Cloudflare\'e eşitleniyor; Cloudflare alan adını henüz etkinleştirmedi') }}</div>
                <div class="np-muted">{{ __('Buradaki her değişiklik birkaç saniye içinde Cloudflare\'e gönderilir. A, AAAA ve CNAME kayıtlarında turuncu bulutla trafiği Cloudflare üzerinden geçirebilirsin.') }}@if ($cfz['status'] !== 'active') {{ __('Alan adı firmasında nameserver olarak şunları yaz') }}: <span class="font-mono">{{ implode(', ', $cfz['ns'] ?? []) }}</span>@endif</div>
            </div>
            @unless (\App\Support\Panel::isUser())<a href="{{ route('dns.cloudflare') }}" wire:navigate class="np-btn !py-2 text-[13px]">{{ __('Cloudflare ayarları') }}</a>@endunless
        </section>
      @else
        <section class="np-card flex flex-wrap items-start gap-3 !py-4" wire:init="runCheck">
            @if (! $chk)
                <span class="np-muted"><x-icon name="refresh" :size="18" /></span><div class="text-sm np-muted">{{ __('Alan adının internette hangi nameserver\'ları gösterdiği denetleniyor…') }}</div>
            @elseif ($chk['error'] ?? false)
                <span class="np-muted"><x-icon name="alert" :size="18" /></span><div class="text-sm np-muted">{{ __('Denetim yapılamadı (internet bağlantısı?).') }}</div>
            @elseif ($chk['delegated'])
                <span style="color:var(--success)"><x-icon name="shield" :size="18" /></span>
                <div class="min-w-0 flex-1 text-sm"><div class="font-semibold">{{ __('Alan adı bu sunucuyu kullanıyor') }}</div>
                    <div class="np-muted">{{ __('İnternetteki nameserver\'lar') }}: <span class="font-mono">{{ implode(', ', $chk['public_ns']) }}</span>@if ($chk['public_ips']) · IP: <span class="font-mono">{{ implode(', ', $chk['public_ips']) }}</span>@endif</div></div>
            @else
                <span style="color:var(--warning)"><x-icon name="alert" :size="18" /></span>
                <div class="min-w-0 flex-1 text-sm">
                    <div class="font-semibold">{{ $chk['public_ns'] ? __('Alan adı başka nameserver\'ları kullanıyor; buradaki kayıtlar etkili değil') : __('Alan adı internette bulunamadı ya da nameserver\'ı yok') }}</div>
                    <div class="np-muted">@if ($chk['public_ns']){{ __('Şu an') }}: <span class="font-mono">{{ implode(', ', $chk['public_ns']) }}</span> · @endif{{ __('Alan adı firmasında şunları yaz') }}: <span class="font-mono">{{ implode(', ', $chk['our_ns']) }}</span>. {{ __('Değişikliğin yayılması birkaç saat sürebilir.') }}</div>
                </div>
                <button type="button" wire:click="runCheck" class="np-btn !py-2 text-[13px]">{{ __('Yeniden denetle') }}</button>
            @endif
        </section>
      @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="relative w-full max-w-[420px]">
                <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="17" /></span>
                <input wire:model.live.debounce.250ms="filter" value="{{ $filter }}" class="np-input !pl-11" placeholder="{{ __('Ad, tür ya da değer ara') }}" aria-label="{{ __('Ara') }}">
            </div>
            <button type="button" wire:click="open('reset')" class="text-[13px] font-semibold np-muted underline-offset-4 hover:underline">{{ __('Şablondan yeniden kur…') }}</button>
        </div>

        <section class="np-card overflow-x-auto !p-0">
            <table class="w-full min-w-[720px] border-collapse text-sm">
                <thead><tr class="text-left text-[12px] uppercase tracking-wide np-muted" style="border-bottom:1px solid var(--border)">
                    <th class="px-5 py-3 font-semibold">{{ __('Ad') }}</th><th class="px-3 py-3 font-semibold">{{ __('Tür') }}</th><th class="px-3 py-3 font-semibold">TTL</th><th class="px-3 py-3 font-semibold">{{ __('Değer') }}</th><th class="px-5 py-3"></th>
                </tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr wire:key="rr-{{ $r['fqdn'] }}-{{ $r['type'] }}" style="border-bottom:1px solid var(--border)">
                            <td class="px-5 py-3 align-top font-mono font-semibold">{{ $r['name'] }}</td>
                            <td class="px-3 py-3 align-top"><span class="np-badge" style="background:var(--surface-2)">{{ $r['type'] }}</span>
                                @if (($data['cloudflare'] ?? null) && in_array($r['type'], ['A', 'AAAA', 'CNAME'], true) && ! \App\Support\Panel::isUser())
                                    @php $px = in_array($r['name'].'|'.$r['type'], $data['cloudflare']['proxied'] ?? [], true); @endphp
                                    <button type="button" wire:click="toggleProxy('{{ $r['name'] }}', '{{ $r['type'] }}')" wire:loading.attr="disabled" class="mt-1.5 flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold" style="background:{{ $px ? '#f38020' : 'var(--surface-2)' }};color:{{ $px ? '#fff' : 'inherit' }}" aria-pressed="{{ $px ? 'true' : 'false' }}" title="{{ $px ? __('Trafik Cloudflare üzerinden geçiyor (tıkla: kapat)') : __('Yalnızca DNS (tıkla: Cloudflare proxy\'sini aç)') }}">{{ $px ? __('Proxy') : __('Yalnızca DNS') }}</button>
                                @endif</td>
                            <td class="px-3 py-3 align-top font-mono text-[13px] np-muted">{{ $r['ttl'] }}</td>
                            <td class="px-3 py-3 align-top font-mono text-[13px]">@foreach ($r['records'] as $v)<div class="break-all">{{ $v }}</div>@endforeach</td>
                            <td class="px-5 py-3 align-top">
                                @if ($r['editable'])
                                    <div class="flex justify-end gap-1.5">
                                        <button type="button" wire:click="open('record', {{ $r['i'] }})" class="grid h-9 w-9 place-items-center rounded-xl" style="background:var(--surface-2)" aria-label="{{ __(':n düzenle', ['n' => $r['name'].' '.$r['type']]) }}" title="{{ __('Düzenle') }}"><x-icon name="edit" :size="15" /></button>
                                        <button type="button" wire:click="open('delete', {{ $r['i'] }})" class="grid h-9 w-9 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __(':n sil', ['n' => $r['name'].' '.$r['type']]) }}" title="{{ __('Sil') }}"><x-icon name="trash" :size="15" /></button>
                                    </div>
                                @else
                                    <div class="text-right text-[12px] np-muted" title="{{ __('Nameserver ayarlarından yönetilir') }}"><x-icon name="key" :size="14" /></div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-10 text-center np-muted">{{ __('Eşleşen kayıt yok') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    @endif

    @if ($modal)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[8vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="zrm-{{ $modal }}">
            <div role="dialog" aria-modal="true" aria-labelledby="zrm-title" class="np-rise w-full max-w-[560px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                @if ($modal === 'record')
                    <form wire:submit="save">
                        <h2 id="zrm-title" class="text-xl font-bold">{{ $editing ? __('Kaydı düzenle') : __('Kayıt ekle') }}</h2>
                        <div class="mt-5 flex flex-col gap-4">
                            <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_130px_150px]">
                                <div class="flex flex-col gap-2"><label for="zr-n" class="text-[13px] font-semibold">{{ __('Ad') }}</label>
                                    <div class="flex items-center gap-1.5"><input id="zr-n" wire:model="mName" class="np-input font-mono" placeholder="@" autocomplete="off" spellcheck="false"><span class="shrink-0 font-mono text-[12px] np-muted">.{{ $zone }}</span></div></div>
                                <div class="flex flex-col gap-2"><label for="zr-t" class="text-[13px] font-semibold">{{ __('Tür') }}</label>
                                    <select id="zr-t" wire:model.live="mType" class="np-input">@foreach (\App\Livewire\Dns\Zone::TYPES as $t)<option value="{{ $t }}" @selected($mType === $t)>{{ $t }}</option>@endforeach</select></div>
                                <div class="flex flex-col gap-2"><label for="zr-ttl" class="text-[13px] font-semibold">TTL</label>
                                    <select id="zr-ttl" wire:model="mTtl" class="np-input">@foreach (\App\Livewire\Dns\Zone::TTLS as $s => $l)<option value="{{ $s }}" @selected($mTtl === $s)>{{ __($l) }}</option>@endforeach
                                        @unless (array_key_exists($mTtl, \App\Livewire\Dns\Zone::TTLS))<option value="{{ $mTtl }}" selected>{{ $mTtl }} sn</option>@endunless</select></div>
                            </div>
                            <p class="-mt-2 text-[12px] np-muted">{{ __('"@" alan adının kendisi; "www" gibi bir ad alt adı belirtir.') }}</p>
                            <div class="flex flex-col gap-2"><label for="zr-v" class="text-[13px] font-semibold">{{ __('Değer') }} <span class="font-normal np-muted">{{ __('(her satıra bir değer)') }}</span></label>
                                <textarea id="zr-v" wire:model="mValues" rows="{{ $mType === 'TXT' ? 4 : 3 }}" class="np-input font-mono text-[13px]" placeholder="{{ $help[$mType][1] ?? '' }}" spellcheck="false"></textarea>
                                <p class="text-[12px] np-muted">{{ $help[$mType][0] ?? '' }} {{ __('Sonu noktayla biten ad tam addır; noktasız tek kelime bu alan adının altında sayılır.') }}</p>
                                {!! $err('mValues') !!}{!! $err('mName') !!}</div>
                        </div>
                        <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                            <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">{{ __('Kaydet') }}</span><span wire:loading wire:target="save">{{ __('Uygulanıyor…') }}</span></button></div>
                    </form>
                @elseif ($modal === 'delete' && $target)
                    <h2 id="zrm-title" class="text-xl font-bold">{{ __('Kayıt silinsin mi?') }}</h2>
                    <p class="mt-2 text-sm np-muted">{!! \App\Support\Locale::html(':n adındaki tüm :t kayıtları silinir.', ['n' => '<span class="font-mono font-semibold" style="color:var(--text)">'.e($target['fqdn']).'</span>', 't' => '<span class="font-semibold" style="color:var(--text)">'.e($target['type']).'</span>']) !!}</p>
                    <div class="mt-3 rounded-xl px-4 py-3 font-mono text-[13px]" style="background:var(--surface-2)">@foreach ($target['records'] as $v)<div class="break-all">{{ $v }}</div>@endforeach</div>
                    {!! $err('confirm') !!}
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="button" wire:click="remove" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Sil') }}</button></div>
                @elseif ($modal === 'presets')
                    <h2 id="zrm-title" class="text-xl font-bold">{{ __('Hazır kayıtlar') }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Seçtiğin hizmetin kayıtları bu bölgeye uygulanır; aynı ad ve türdeki eski kayıtların yerini alır. SPF birleştirilir (mevcut izinler korunur).') }}</p>
                    <div class="mt-4 flex flex-col gap-2.5">
                        @foreach (config('dns-presets') as $k => $p)
                            <div class="flex flex-wrap items-center gap-3 rounded-xl border px-4 py-3" style="border-color:var(--border)">
                                <div class="min-w-0 flex-1"><div class="text-sm font-semibold">{{ __($p['label']) }}</div><div class="text-[12px] np-muted">{{ str_replace('{domain}', $zone, __($p['note'])) }}</div></div>
                                <button type="button" wire:click="applyPreset('{{ $k }}')" wire:loading.attr="disabled" class="np-btn !py-2 text-[13px]">{{ __('Uygula') }}</button>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-6 flex justify-end"><button type="button" wire:click="close" class="np-btn">{{ __('Kapat') }}</button></div>
                @elseif ($modal === 'reset')
                    <form wire:submit="resetZone">
                        <h2 id="zrm-title" class="text-xl font-bold">{{ __('Bölge şablondan yeniden kurulsun mu?') }}</h2>
                        <p class="mt-2 text-sm np-muted">{{ __('Tüm kayıtlar silinir ve kayıt şablonundaki varsayılan kayıtlar yazılır. Eski kayıtlar sunucuda yedeklenir. Elle eklediğin kayıtları (ör. Google doğrulama, DKIM) yeniden eklemen gerekir.') }}</p>
                        <div class="mt-4 flex flex-col gap-2"><label for="zr-c" class="text-[13px] font-semibold">{!! \App\Support\Locale::html('Onaylamak için :x yaz', ['x' => '<span class="font-mono">'.e($zone).'</span>']) !!}</label>
                            <input id="zr-c" wire:model="confirm" class="np-input font-mono" autocomplete="off" spellcheck="false" autofocus>{!! $err('confirm') !!}</div>
                        <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                            <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Yeniden kur') }}</button></div>
                    </form>
                @endif
            </div>
        </div>
    @endif
</div>
