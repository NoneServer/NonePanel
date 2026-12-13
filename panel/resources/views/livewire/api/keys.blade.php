@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $fmt = fn ($t) => $t ? $t->timezone(config('app.timezone'))->translatedFormat('j M Y H:i') : '—';
    $copy = '$copy($el.dataset.v)'; // CSP uyumlu yardımcı (#108)
    $abil = \App\Models\ApiToken::ABILITIES;
    $respNote = __('Yanıt: {"ok": true, "data": …} ya da {"ok": false, "error": {"code": …, "message": …}}. Hata kodları: unauthorized (401), forbidden / ip_not_allowed (403), not_found (404), conflict (409), invalid_params (422), rate_limited (429).');
    $endpoints = [
        ['GET', '/accounts', 'accounts:read', __('Hesap listesi (?status=active|suspended, ?domain=)')],
        ['GET', '/accounts/{kullanıcı}', 'accounts:read', __('Hesap ayrıntısı ve kullanım')],
        ['POST', '/accounts', 'accounts:write', __('Hesap aç: domain, package (ad ya da kimlik), isteğe bağlı username, php, email, password. Parola gönderilmezse üretilir ve yanıtta döner.')],
        ['POST', '/accounts/{kullanıcı}/suspend', 'accounts:write', __('Askıya al (reason)')],
        ['POST', '/accounts/{kullanıcı}/unsuspend', 'accounts:write', __('Askıdan çıkar')],
        ['POST', '/accounts/{kullanıcı}/password', 'accounts:write', __('Yeni SFTP/panel parolası (password gönderilmezse üretilir)')],
        ['POST', '/accounts/{kullanıcı}/package', 'accounts:write', __('Paket değiştir (package)')],
        ['DELETE', '/accounts/{kullanıcı}', 'accounts:delete', __('Hesabı sil (confirm = kullanıcı adı)')],
        ['POST', '/accounts/{kullanıcı}/login', 'accounts:login', __('Müşteri paneline 60 sn geçerli tek kullanımlık giriş adresi')],
        ['GET', '/packages', 'packages:read', __('Paket listesi')],
        ['GET', '/server', 'server:read', __('Sunucu özeti')],
    ];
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

    <details class="np-card !p-0">
        <summary class="cursor-pointer px-5 py-4 text-[15px] font-bold">{{ __('API belgeleri') }}</summary>
        <div class="flex flex-col gap-4 border-t px-5 py-4 text-[13px]" style="border-color:var(--border)">
            <p>{{ __('Adres') }}: <span class="font-mono font-semibold">{{ $base }}</span> · {{ __('Kimlik: "Authorization: Bearer <anahtar>" başlığı. İstek ve yanıt JSON. Anahtar başına dakikada 120 istek.') }}</p>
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
</div>
