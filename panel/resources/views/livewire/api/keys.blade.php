@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $fmt = fn ($t) => $t ? $t->timezone(config('app.timezone'))->translatedFormat('j M Y H:i') : '—';
    $copy = '$copy($el.dataset.v)'; // CSP uyumlu yardımcı (#108)
    $abil = \App\Models\ApiToken::ABILITIES;
    $respNote = __('Yanıt: {"ok": true, "data": …} ya da {"ok": false, "error": {"code": …, "message": …}}. Hata kodları: unauthorized (401), forbidden / ip_not_allowed (403), not_found (404), conflict (409), invalid_params (422), rate_limited / bulk_limited (429).');
    $endpoints = [
        ['GET', '/accounts', 'accounts:read', __('Hesap listesi (?status=active|suspended, ?domain=)')],
        ['GET', '/accounts/{kullanıcı}', 'accounts:read', __('Hesap ayrıntısı, kullanım ve bağlantı bilgileri (müşteri paneli, SFTP, e-posta sunucuları, nameserver)')],
        ['POST', '/accounts', 'accounts:write', __('Hesap aç: domain, package (ad ya da kimlik), isteğe bağlı username, php, email, password, billing_cycle (none | monthly | yearly | custom), expires_at, notify (none | activation | password). notify=activation müşteriye parola yerine tek kullanımlık parola belirleme bağlantısı yollar (önerilen).')],
        ['POST', '/accounts/{kullanıcı}/renew', 'accounts:write', __('Süreyi uzat: period (monthly | yearly) ya da expires_at. Süresi dolduğu için askıya alınmış hesap askıdan çıkar.')],
        ['POST', '/accounts/{kullanıcı}/activation', 'accounts:write', __('Yeni parola belirleme bağlantısı gönder (email; boşsa hesaptaki adres). Öncekini geçersiz kılar.')],
        ['POST', '/accounts/{kullanıcı}/suspend', 'accounts:write', __('Askıya al (reason)')],
        ['POST', '/accounts/{kullanıcı}/unsuspend', 'accounts:write', __('Askıdan çıkar')],
        ['POST', '/accounts/{kullanıcı}/password', 'accounts:write', __('Yeni SFTP/panel parolası (password gönderilmezse üretilir)')],
        ['POST', '/accounts/{kullanıcı}/package', 'accounts:write', __('Paket değiştir (package)')],
        ['DELETE', '/accounts/{kullanıcı}', 'accounts:delete', __('Hesabı sil (confirm = kullanıcı adı). Güvenlik önlemlerindeki bekleme süresi kadar askıda bekler, sonra silinir; yanıt 202 ve delete_at döner.')],
        ['POST', '/accounts/{kullanıcı}/login', 'accounts:login', __('Müşteri paneline 60 sn geçerli tek kullanımlık giriş adresi')],
        ['GET', '/packages', 'packages:read', __('Paket listesi: ad, açıklama (TR/EN) ve sınırlar')],
        ['GET', '/server', 'server:read', __('Sunucu özeti')],
        ['GET', '/accounts/{kullanıcı}/domains', 'domains:read', __('Hesabın ek ve alt alan adları')],
        ['POST', '/accounts/{kullanıcı}/domains', 'domains:write', __('Alan adı ekle: name, kind (addon | sub), www, docroot')],
        ['DELETE', '/accounts/{kullanıcı}/domains/{ad}', 'domains:write', __('Alan adını kaldır (confirm = alan adı, delete_files)')],
        ['GET', '/accounts/{kullanıcı}/ssl', 'ssl:read', __('Sertifikalar ve bitiş tarihleri')],
        ['POST', '/accounts/{kullanıcı}/ssl', 'ssl:write', __('Let\'s Encrypt sertifikası al: domain, include_www, wildcard')],
        ['GET', '/accounts/{kullanıcı}/databases', 'databases:read', __('Veritabanları ve kullanıcıları')],
        ['POST', '/accounts/{kullanıcı}/databases', 'databases:write', __('Veritabanı aç: name; user verilirse kullanıcısı da açılır ve tam yetki alır (password gönderilmezse üretilir)')],
        ['DELETE', '/accounts/{kullanıcı}/databases/{ad}', 'databases:write', __('Veritabanını sil (confirm = ad)')],
        ['GET', '/accounts/{kullanıcı}/mailboxes', 'mail:read', __('E-posta kutuları ve kullanımı')],
        ['POST', '/accounts/{kullanıcı}/mailboxes', 'mail:write', __('Kutu aç: domain, local, quota_mb, password (gönderilmezse üretilir)')],
        ['DELETE', '/accounts/{kullanıcı}/mailboxes/{adres}', 'mail:write', __('Kutuyu sil (confirm = adres)')],
        ['GET', '/dns/zones', 'dns:read', __('DNS bölgeleri')],
        ['GET', '/dns/zones/{bölge}', 'dns:read', __('Bölgenin kayıtları')],
        ['PUT', '/dns/zones/{bölge}/records', 'dns:write', __('Kayıt kümesi yaz: name, type, ttl, records (boş liste = sil)')],
        ['GET', '/backups', 'backup:read', __('Yedekleme ayarları özeti, işler ve alınmış yedekler')],
        ['POST', '/backups/run', 'backup:write', __('Yedeği hemen başlat (accounts: isteğe bağlı kullanıcı adı listesi)')],
        ['GET', '/jobs', 'jobs:read', __('Arka planda süren işler ve ilerlemesi')],
    ];
    $hookEvents = \App\Models\Webhook::EVENTS;
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('API anahtarları') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Faturalama sistemin (ör. WHMCS) ya da kendi betiklerin hesap açıp askıya alabilsin diye anahtar oluştur. Her anahtara yalnızca gereken yetkileri ver; mümkünse IP adresiyle sınırla. Anahtar yalnızca oluşturulurken gösterilir.') }}</p>
        </div>
        <button type="button" wire:click="open" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="plus" :size="16" />{{ __('Anahtar oluştur') }}</button>
    </section>

    <section class="flex flex-col gap-2.5">
        @forelse ($tokens as $t)
            @php $dead = ! $t->usable(); @endphp
            <article wire:key="t-{{ $t->id }}" class="np-card np-rise flex flex-wrap items-center gap-4 !p-5" style="{{ $dead ? 'opacity:.6' : '' }}">
                <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="key" :size="18" /></span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2"><span class="font-semibold">{{ $t->name }}</span>
                        <span class="np-badge font-mono" style="background:var(--surface-2)">np_{{ $t->prefix }}_…</span>
                        @if ($t->revoked_at)<span class="np-badge" style="color:var(--accent-text)">{{ __('iptal edildi') }}</span>
                        @elseif ($t->expires_at && $t->expires_at->isPast())<span class="np-badge" style="color:var(--warning)">{{ __('süresi doldu') }}</span>@endif</div>
                    <div class="mt-1 flex flex-wrap gap-1.5">@foreach ($t->abilities as $a)<span class="np-badge font-mono text-[11px]" style="background:var(--surface-2)">{{ $a }}</span>@endforeach</div>
                    <div class="mt-1 text-[12px] np-muted">
                        {{ __('Son kullanım: :t', ['t' => $fmt($t->last_used_at)]) }}@if ($t->last_used_ip) · <span class="font-mono">{{ $t->last_used_ip }}</span>@endif
                        · {{ $t->allowed_ips ? __('Yalnızca: :ips', ['ips' => implode(', ', $t->allowed_ips)]) : __('Her IP') }}
                        · {{ __('dakikada :n istek', ['n' => $t->rate_limit ?: 120]) }}
                        @if ($t->expires_at) · {{ __('Bitiş: :t', ['t' => $t->expires_at->translatedFormat('j M Y')]) }}@endif
                    </div>
                </div>
                @unless ($t->revoked_at)<button type="button" wire:click="$set('revoking', {{ $t->id }})" class="np-btn !py-2 text-[13px]">{{ __('İptal et') }}</button>@endunless
            </article>
        @empty
            <div class="np-card flex flex-col items-center gap-2 py-12 text-center">
                <span class="np-muted"><x-icon name="key" :size="32" /></span>
                <h2 class="text-lg font-bold">{{ __('Henüz API anahtarı yok') }}</h2>
            </div>
        @endforelse
    </section>

    {{-- Faturalama sistemi ele geçirilirse diye (0.1.7) --}}
    <section class="np-card flex flex-col gap-4 !p-6" aria-labelledby="safe-title">
        <div><h2 id="safe-title" class="text-lg font-bold">{{ __('Güvenlik önlemleri') }}</h2>
            <p class="mt-1 text-[13px] np-muted">{{ __('Bir anahtar ya da onu kullanan faturalama sistemi ele geçirilirse hasarı sınırlar.') }}</p></div>
        <form wire:submit="saveSafety" class="grid gap-4 sm:grid-cols-2">
            <div class="flex flex-col gap-1.5"><label for="s-dd" class="text-[12px] font-semibold np-muted">{{ __('API ile silinen hesap kaç gün sonra silinsin') }}</label>
                <input id="s-dd" type="number" min="0" max="90" wire:model="deleteDelay" class="np-input font-mono">
                <p class="text-[12px] np-muted">{{ __('Bu sürede hesap askıda bekler; Hesaplar sayfasından etkinleştirirsen silme iptal olur. 0 = hemen sil (önerilmez).') }}</p>{!! $err('deleteDelay') !!}</div>
            <div class="flex flex-col gap-1.5"><label for="s-bl" class="text-[12px] font-semibold np-muted">{{ __('Anahtar başına saatte en fazla hesap işlemi') }}</label>
                <input id="s-bl" type="number" min="0" max="1000" wire:model="bulkLimit" class="np-input font-mono">
                <p class="text-[12px] np-muted">{{ __('Hesap açma, askıya alma ve silme sayılır. Aşılırsa istekler bir saat reddedilir ve sana kritik bildirim gelir. 0 = sınırsız.') }}</p>{!! $err('bulkLimit') !!}</div>
            <div class="flex flex-wrap items-end gap-3 sm:col-span-2">
                <div class="flex flex-col gap-1.5"><label for="s-otp" class="text-[12px] font-semibold np-muted">{{ __('İki adımlı doğrulama kodu (korumayı gevşetiyorsan)') }}</label>
                    <input id="s-otp" wire:model="safeOtp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="np-input w-[180px] font-mono tracking-[4px]">{!! $err('safeOtp') !!}</div>
                <button type="submit" class="np-btn np-btn-primary">{{ __('Kaydet') }}</button>
            </div>
        </form>
    </section>

    <section class="flex flex-col gap-3" aria-labelledby="wh-title">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div><h2 id="wh-title" class="text-xl font-bold">{{ __('Webhook\'lar') }}</h2>
                <p class="mt-1 max-w-[780px] text-[13px] np-muted">{{ __('Hesap açılınca, askıya alınınca, silinince ya da bir uyarı oluşunca NonePanel verdiğin HTTPS adresine imzalı bir istek gönderir. Faturalama sistemin ya da kendi otomasyonun böylece beklemeden haberdar olur.') }}</p></div>
            <button type="button" wire:click="openHook" class="np-btn inline-flex items-center gap-2"><x-icon name="plus" :size="16" />{{ __('Webhook ekle') }}</button>
        </div>
        @forelse ($hooks as $h)
            <article wire:key="h-{{ $h->id }}" class="np-card flex flex-col gap-3 !p-5" style="{{ $h->enabled ? '' : 'opacity:.65' }}">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="send" :size="18" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2"><span class="font-semibold">{{ $h->name }}</span>
                            @if (! $h->enabled)<span class="np-badge np-badge-off">{{ __('kapalı') }}</span>@endif
                            @if ($h->fails > 0)<span class="np-badge np-badge-warn">{{ __(':n başarısız teslim', ['n' => $h->fails]) }}</span>@endif</div>
                        <div class="truncate font-mono text-[12px] np-muted">{{ $h->url }}</div>
                        <div class="mt-1 flex flex-wrap gap-1.5">@foreach ($h->events as $ev)<span class="np-badge font-mono text-[11px]" style="background:var(--surface-2)">{{ $ev }}</span>@endforeach</div>
                        <div class="mt-1 text-[12px] np-muted">{{ __('Son teslim: :t', ['t' => $fmt($h->last_at)]) }}@if ($h->last_status) · HTTP {{ $h->last_status }}@endif</div>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" wire:click="testHook({{ $h->id }})" wire:loading.attr="disabled" wire:target="testHook({{ $h->id }})" class="np-btn !py-2 text-[13px]">{{ __('Deneme gönder') }}</button>
                        <button type="button" wire:click="$set('hViewing', {{ $hViewing === $h->id ? 'null' : $h->id }})" class="np-btn !py-2 text-[13px]">{{ __('Teslimler') }}</button>
                        <button type="button" wire:click="toggleHook({{ $h->id }})" class="np-btn !py-2 text-[13px]">{{ $h->enabled ? __('Kapat') : __('Aç') }}</button>
                        <button type="button" wire:click="$set('hDeleting', {{ $h->id }})" class="np-btn !py-2 text-[13px]" style="color:var(--accent-text)">{{ __('Sil') }}</button>
                    </div>
                </div>
                @if ($hViewing === $h->id)
                    <div class="overflow-x-auto border-t pt-3" style="border-color:var(--border)">
                        <table class="w-full min-w-[560px] text-[12.5px]">
                            <thead><tr class="text-left np-muted"><th class="py-1.5 font-semibold">{{ __('Zaman') }}</th><th class="py-1.5 font-semibold">{{ __('Olay') }}</th><th class="py-1.5 font-semibold">{{ __('Durum') }}</th><th class="py-1.5 font-semibold">{{ __('Deneme') }}</th><th class="py-1.5 font-semibold">{{ __('Sonuç') }}</th></tr></thead>
                            <tbody>
                                @forelse ($deliveries as $d)
                                    <tr class="border-t" style="border-color:var(--border)"><td class="py-1.5 font-mono np-muted">{{ $fmt($d->created_at) }}</td><td class="py-1.5 font-mono">{{ $d->event }}</td>
                                        <td class="py-1.5">@if ($d->state === 'ok')<span class="np-badge np-badge-ok">{{ __('teslim edildi') }}</span>@elseif ($d->state === 'pending')<span class="np-badge np-badge-warn">{{ __('yeniden denenecek') }}</span>@else<span class="np-badge np-badge-accent">{{ __('başarısız') }}</span>@endif</td>
                                        <td class="py-1.5 font-mono">{{ $d->attempts }}</td><td class="py-1.5 font-mono">{{ $d->status ? 'HTTP '.$d->status : '' }} {{ $d->error }} @if ($d->ms)<span class="np-muted">{{ $d->ms }} ms</span>@endif</td></tr>
                                @empty
                                    <tr><td colspan="5" class="py-2 np-muted">{{ __('Henüz teslim yok.') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif
            </article>
        @empty
            <p class="text-[13px] np-muted">{{ __('Henüz webhook yok.') }}</p>
        @endforelse
    </section>

    <details class="np-card !p-0">
        <summary class="cursor-pointer px-5 py-4 text-[15px] font-bold">{{ __('Webhook imzasını doğrulama') }}</summary>
        <div class="flex flex-col gap-3 border-t px-5 py-4 text-[13px]" style="border-color:var(--border)">
            <p>{{ __('Her istek JSON gövdeyle POST edilir: {"id", "event", "created_at", "data"}. Başlıklar: X-NonePanel-Event, X-NonePanel-Delivery (benzersiz kimlik; aynı kimlik ikinci kez gelirse yok say) ve X-NonePanel-Signature.') }}</p>
            <p>{{ __('İmza "t=<zaman>,v1=<imza>" biçimindedir. İmza, webhook\'un gizli anahtarıyla "<zaman>.<ham gövde>" metninin HMAC-SHA256 değeridir (onaltılık). Zaman 5 dakikadan eskiyse isteği reddet.') }}</p>
            <pre class="overflow-x-auto rounded-xl p-3 font-mono text-[12px]" style="background:var(--surface-2)">$body = file_get_contents('php://input');
parse_str(str_replace(',', '&', $_SERVER['HTTP_X_NONEPANEL_SIGNATURE'] ?? ''), $sig);
$ok = isset($sig['t'], $sig['v1']) && abs(time() - (int) $sig['t']) < 300
   && hash_equals(hash_hmac('sha256', $sig['t'].'.'.$body, 'whsec_…'), $sig['v1']);</pre>
            <p class="np-muted">{{ __('2xx dışındaki yanıtlar ve zaman aşımı (10 sn) başarısız sayılır; 1, 5, 15, 60 ve 240 dakika sonra yeniden denenir. Art arda 50 başarısız teslimden sonra webhook kendiliğinden kapanır. Yönlendirmeler izlenmez; adres iç ağa ya da bu sunucuya çıkamaz.') }}</p>
        </div>
    </details>

    <details class="np-card !p-0">
        <summary class="cursor-pointer px-5 py-4 text-[15px] font-bold">{{ __('API belgeleri') }}</summary>
        <div class="flex flex-col gap-4 border-t px-5 py-4 text-[13px]" style="border-color:var(--border)">
            <p>{{ __('Adres') }}: <span class="font-mono font-semibold">{{ $base }}</span> · {{ __('Kimlik: "Authorization: Bearer <anahtar>" başlığı. İstek ve yanıt JSON. Anahtar başına dakikada 120 istek (anahtarda değiştirilebilir); aşılınca 429 ve Retry-After.') }}</p>
            <p>{{ __('Tekrar güvenliği: değişiklik yapan isteklere "Idempotency-Key: <benzersiz-değer>" başlığı ekle. Bağlantı koptuğunda aynı anahtarla yeniden gönderirsen işlem ikinci kez yapılmaz, ilk yanıt aynen döner (Idempotent-Replayed: true). Anahtar 24 saat saklanır.') }}</p>
            <div class="overflow-x-auto"><table class="w-full">
                <thead><tr class="text-left np-muted"><th class="py-2 pr-3 font-semibold">{{ __('Yöntem') }}</th><th class="py-2 pr-3 font-semibold">{{ __('Adres') }}</th><th class="py-2 pr-3 font-semibold">{{ __('Yetki') }}</th><th class="py-2 font-semibold">{{ __('Açıklama') }}</th></tr></thead>
                <tbody>@foreach ($endpoints as [$m, $u, $a, $d])<tr class="border-t" style="border-color:var(--border)"><td class="py-2 pr-3 font-mono font-semibold">{{ $m }}</td><td class="py-2 pr-3 font-mono">{{ $u }}</td><td class="py-2 pr-3 font-mono np-muted">{{ $a }}</td><td class="py-2">{{ $d }}</td></tr>@endforeach</tbody>
            </table></div>
            <div><p class="mb-1 font-semibold">{{ __('Örnek: hesap aç') }}</p>
                <pre class="overflow-x-auto rounded-xl p-3 font-mono text-[12px]" style="background:var(--surface-2)">curl -s -X POST {{ $base }}/accounts \
  -H "Authorization: Bearer np_xxxxxxxx_…" -H "Content-Type: application/json" \
  -d '{"domain":"ornek.com","package":"Başlangıç","email":"musteri@ornek.com"}'</pre></div>
            <p class="np-muted">{{ $respNote }}</p>
        </div>
    </details>

    <details class="np-card !p-0">
        <summary class="cursor-pointer px-5 py-4 text-[15px] font-bold">{{ __('MCP: yapay zekâ istemcilerini bağla') }}</summary>
        <div class="flex flex-col gap-3 border-t px-5 py-4 text-[13px]" style="border-color:var(--border)">
            <p>{{ __('Claude, Cursor ya da MCP destekleyen başka bir istemci sunucuya bu adresten bağlanır. Asistanla aynı araçlar sunulur; değişiklik araçları için anahtarda "mcp:write" yetkisi gerekir ve onayı istemci sorar. Silme, parola ve kabuk işlemleri yoktur.') }}</p>
            <p>{{ __('Adres') }}: <span class="font-mono font-semibold">{{ url('/api/mcp') }}</span> · {{ __('Taşıma: Streamable HTTP. Kimlik: "Authorization: Bearer <anahtar>" (en az "mcp:read" yetkisi).') }}</p>
            <div><p class="mb-1 font-semibold">{{ __('Örnek istemci ayarı') }}</p>
                <pre class="overflow-x-auto rounded-xl p-3 font-mono text-[12px]" style="background:var(--surface-2)">{
  "mcpServers": {
    "nonepanel": {
      "type": "http",
      "url": "{{ url('/api/mcp') }}",
      "headers": { "Authorization": "Bearer np_xxxxxxxx_…" }
    }
  }
}</pre></div>
            <p class="np-muted">{{ __('Panelin sertifikası güvenilir değilse (kendinden imzalı) istemci bağlanmayabilir; önce panele geçerli bir sertifika al. Anahtara IP kısıtı koyman önerilir.') }}</p>
        </div>
    </details>

    @if ($creating)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[6vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('creating', false)" wire:key="m-new">
            <div role="dialog" aria-modal="true" aria-labelledby="k-t" class="np-rise w-full max-w-[600px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="k-t" class="text-xl font-bold">{{ $plain ? __('Anahtarın hazır') : __('Anahtar oluştur') }}</h2>
                @if ($plain)
                    <div class="mt-4 rounded-xl px-4 py-3 text-[13px]" style="background:var(--warning-soft)">{{ __('Bu anahtar bir daha gösterilmez. Şimdi kopyalayıp kullanacağın sisteme kaydet. Kaybedersen iptal edip yenisini oluştur.') }}</div>
                    <div class="mt-4 break-all rounded-2xl p-4 font-mono text-[14px] font-bold" style="background:var(--surface-2)">{{ $plain }}</div>
                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" class="np-btn" data-v="{{ $plain }}" x-on:click="{{ $copy }}">{{ __('Kopyala') }}</button>
                        <button type="button" wire:click="$set('creating', false)" class="np-btn np-btn-primary">{{ __('Tamam') }}</button>
                    </div>
                @else
                    <form wire:submit="create" class="mt-5 flex flex-col gap-4">
                        <div class="flex flex-col gap-1.5"><label for="k-n" class="text-[12px] font-semibold np-muted">{{ __('Ad') }}</label>
                            <input id="k-n" wire:model="name" maxlength="80" class="np-input" placeholder="WHMCS" autofocus>{!! $err('name') !!}</div>
                        <div class="flex flex-wrap items-center gap-3 rounded-xl p-3" style="background:var(--surface-2)">
                            <div class="min-w-0 flex-1 text-[13px]"><span class="font-semibold">{{ __('Faturalama sistemi için mi?') }}</span> <span class="np-muted">{{ __('Önerilen yetkileri seçer: hesap açma, askıya alma, süre uzatma, panele giriş bağlantısı ve paket listesi. Silme yetkisi verilmez, IP adresi zorunlu olur.') }}</span></div>
                            <button type="button" wire:click="useBillingPreset" class="np-btn !py-1.5 text-[13px]">{{ $billingPreset ? __('Seçildi') : __('Faturalama şablonu') }}</button>
                        </div>
                        <fieldset class="flex flex-col gap-2"><legend class="mb-1 text-[12px] font-semibold np-muted">{{ __('Yetkiler') }}</legend>
                            @foreach ($abil as $k => [$l, $d])
                                <label class="flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model="abilities" value="{{ $k }}" class="mt-1">
                                    <span><span class="block text-sm font-semibold">{{ __($l) }} <span class="font-mono text-[11px] font-normal np-muted">{{ $k }}</span></span><span class="block text-[12px] np-muted">{{ __($d) }}</span></span></label>
                            @endforeach
                            {!! $err('abilities') !!}
                        </fieldset>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="flex flex-col gap-1.5"><label for="k-ip" class="text-[12px] font-semibold np-muted">{{ __('İzinli IP adresleri (isteğe bağlı)') }}</label>
                                <input id="k-ip" wire:model="ips" class="np-input font-mono" placeholder="203.0.113.10, 198.51.100.0/24">{!! $err('ips') !!}</div>
                            <div class="flex flex-col gap-1.5"><label for="k-e" class="text-[12px] font-semibold np-muted">{{ __('Bitiş tarihi (isteğe bağlı)') }}</label>
                                <input id="k-e" type="date" wire:model="expires" class="np-input">{!! $err('expires') !!}</div>
                            <div class="flex flex-col gap-1.5 sm:col-span-2"><label for="k-r" class="text-[12px] font-semibold np-muted">{{ __('Dakikada en fazla istek (boş = 120)') }}</label>
                                <input id="k-r" type="number" min="1" max="6000" wire:model="rate" class="np-input font-mono" placeholder="120">{!! $err('rate') !!}</div>
                        </div>
                        <div class="flex flex-col gap-1.5"><label for="k-otp" class="text-[12px] font-semibold np-muted">{{ __('İki adımlı doğrulama kodu') }}</label>
                            <input id="k-otp" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="np-input font-mono text-lg tracking-[6px]">{!! $err('otp') !!}</div>
                        <div class="flex justify-end gap-2">
                            <button type="button" wire:click="$set('creating', false)" class="np-btn">{{ __('Vazgeç') }}</button>
                            <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="create">{{ __('Oluştur') }}</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    @endif

    @if ($revoking)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('revoking', null)" wire:key="m-rv">
            <div role="dialog" aria-modal="true" aria-labelledby="rv-t" class="np-rise w-full max-w-[440px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="rv-t" class="text-xl font-bold">{{ __('Anahtarı iptal et') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Bu anahtarı kullanan sistemler hemen erişimini kaybeder. Geri alınamaz.') }}</p>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('revoking', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="revoke" class="np-btn np-btn-primary">{{ __('İptal et') }}</button>
                </div>
            </div>
        </div>
    @endif
    @if ($hookOpen)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[6vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('hookOpen', false)" wire:key="m-hook">
            <div role="dialog" aria-modal="true" aria-labelledby="h-t" class="np-rise w-full max-w-[600px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="h-t" class="text-xl font-bold">{{ $hSecret ? __('Webhook eklendi') : __('Webhook ekle') }}</h2>
                @if ($hSecret)
                    <div class="mt-4 rounded-xl px-4 py-3 text-[13px]" style="background:var(--warning-soft)">{{ __('İmza gizli anahtarı bir daha gösterilmez. Gelen istekleri doğrulamak için şimdi kopyalayıp alıcı tarafa kaydet.') }}</div>
                    <div class="mt-4 break-all rounded-2xl p-4 font-mono text-[14px] font-bold" style="background:var(--surface-2)">{{ $hSecret }}</div>
                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" class="np-btn" data-v="{{ $hSecret }}" x-on:click="{{ $copy }}">{{ __('Kopyala') }}</button>
                        <button type="button" wire:click="$set('hookOpen', false)" class="np-btn np-btn-primary">{{ __('Tamam') }}</button>
                    </div>
                @else
                    <form wire:submit="createHook" class="mt-5 flex flex-col gap-4">
                        <div class="flex flex-col gap-1.5"><label for="h-n" class="text-[12px] font-semibold np-muted">{{ __('Ad') }}</label>
                            <input id="h-n" wire:model="hName" maxlength="80" class="np-input" placeholder="WHMCS">{!! $err('hName') !!}</div>
                        <div class="flex flex-col gap-1.5"><label for="h-u" class="text-[12px] font-semibold np-muted">{{ __('Adres (HTTPS)') }}</label>
                            <input id="h-u" wire:model="hUrl" maxlength="500" class="np-input font-mono" placeholder="https://ornek.com/nonepanel-webhook">{!! $err('hUrl') !!}</div>
                        <fieldset class="flex flex-col gap-2"><legend class="mb-1 text-[12px] font-semibold np-muted">{{ __('Olaylar') }}</legend>
                            @foreach ($hookEvents as $k => $l)
                                <label class="flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model="hEvents" value="{{ $k }}" class="mt-1">
                                    <span><span class="block text-sm font-semibold">{{ __($l) }}</span><span class="block font-mono text-[11px] np-muted">{{ $k }}</span></span></label>
                            @endforeach
                            {!! $err('hEvents') !!}
                        </fieldset>
                        <div class="flex flex-col gap-1.5"><label for="h-otp" class="text-[12px] font-semibold np-muted">{{ __('İki adımlı doğrulama kodu') }}</label>
                            <input id="h-otp" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="np-input font-mono text-lg tracking-[6px]">{!! $err('otp') !!}</div>
                        <div class="flex justify-end gap-2">
                            <button type="button" wire:click="$set('hookOpen', false)" class="np-btn">{{ __('Vazgeç') }}</button>
                            <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="createHook">{{ __('Ekle') }}</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    @endif

    @if ($hDeleting)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('hDeleting', null)" wire:key="m-hdel">
            <div role="dialog" aria-modal="true" aria-labelledby="hd-t" class="np-rise w-full max-w-[440px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="hd-t" class="text-xl font-bold">{{ __('Webhook silinsin mi?') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Bu adrese artık olay gönderilmez; bekleyen teslimler ve teslim geçmişi de silinir.') }}</p>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('hDeleting', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="deleteHook" class="np-btn np-btn-primary">{{ __('Sil') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
