@php
    $on = (bool) ($cfg['enabled'] ?? false);
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $notes = [
        'gmail' => __('Hesapta 2 adımlı doğrulama açık olmalı; parola yerine bir uygulama şifresi gir. Bu servis yalnızca hesabın kendi adresinden (ve hesapta onaylanmış takma adlardan) gönderir, diğer gönderenlerin adresi bu hesapla değiştirilir. Günlük gönderim sınırı vardır.'),
        'm365' => __('Exchange yöneticisi bu posta kutusu için SMTP AUTH\'u açmalı. Microsoft, Aralık 2026 sonundan itibaren parola ile SMTP girişini varsayılan olarak kapatıyor; yeni kiracılarda kullanılamayabilir. Yalnızca kutunun kendi adresinden gönderir.'),
        'service' => __('Birçok alan adından gönderim için uygun. Gönderen alan adlarını servisin panelinde doğrulaman gerekir (servisin verdiği DNS kayıtları).'),
        'ses' => __('Kullanıcı adı ve parola SES panelindeki "SMTP credentials" ile oluşturulur (IAM erişim anahtarı değil). Sunucu adresi bölgene göre değişir. Gönderen alan adlarını SES\'te doğrula; yeni hesaplar deneme modunda yalnızca doğrulanmış adreslere gönderir.'),
        'custom' => __('Kendi SMTP sunucun ya da başka bir servis. Sunucunun geçerli bir TLS sertifikası olmalı.'),
    ];
    $p = $providers[$provider] ?? $providers['custom'];
    $spf = $p[4];
    if ($provider === 'zoho' && str_ends_with($host, '.com')) { $spf = 'include:zoho.com'; }
    if ($provider === 'mailgun' && $host === 'smtp.mailgun.org') { $spf = 'include:mailgun.org'; }
@endphp
<section class="np-card flex flex-col gap-3 !p-5" id="dis-smtp">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 class="flex items-center gap-2 text-lg font-bold">{{ __('Dış SMTP ile gönderim') }}
                @if ($on)<span class="np-badge np-badge-ok">{{ __('açık') }}</span>@else<span class="np-badge np-badge-off">{{ __('kapalı') }}</span>@endif
            </h2>
            @if ($on)
                <p class="mt-1 text-[13px] np-muted">
                    {{ ($cfg['scope'] ?? 'all') === 'all'
                        ? __('Sunucudan çıkan tüm e-posta :h üzerinden gönderiliyor.', ['h' => $cfg['host'] ?? ''])
                        : __(':d alan adlarının e-postası :h üzerinden, diğerleri doğrudan gönderiliyor.', ['d' => implode(', ', $cfg['domains'] ?? []), 'h' => $cfg['host'] ?? '']) }}
                    <span class="font-mono">{{ $cfg['username'] ?? '' }}</span>
                </p>
            @else
                <p class="mt-1 max-w-[760px] text-[13px] np-muted">{{ __('E-posta doğrudan bu sunucudan gönderiliyor. Ters DNS (PTR) kaydı alamıyorsan ya da iletiler istenmeyenlere düşüyorsa Gmail, Microsoft 365, Brevo, Amazon SES gibi bir servis üzerinden gönderebilirsin.') }}</p>
            @endif
            @if ($error)<p class="mt-1 text-[13px]" style="color:var(--accent-text)">{{ $error }}</p>@endif
        </div>
        <div class="flex shrink-0 gap-2">
            <button type="button" wire:click="edit" class="np-btn {{ $on ? '' : 'np-btn-primary' }} !h-9 text-[13px]">{{ $on ? __('Düzenle') : __('Ayarla') }}</button>
            @if ($on)<button type="button" wire:click="disable" wire:loading.attr="disabled" class="np-btn !h-9 text-[13px]">{{ __('Kapat') }}</button>@endif
        </div>
    </div>

    @if ($open)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[6vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('open', false)">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="rl-t" class="np-rise flex max-h-[90vh] w-full max-w-[640px] flex-col gap-4 overflow-y-auto rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <div>
                    <h2 id="rl-t" class="text-xl font-bold">{{ __('Dış SMTP ile gönderim') }}</h2>
                    <p class="mt-1 text-[13px] np-muted">{{ __('Kaydederken sunucuya bağlanıp kullanıcı adı ve parola denenir; kabul edilmezse ayar kaydedilmez. Parola panelde saklanmaz ve bir daha gösterilmez.') }}</p>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="rl-p" class="text-[13px] font-semibold">{{ __('Servis') }}</label>
                    <select id="rl-p" wire:model.live="provider" class="np-input">@foreach ($providers as $k => $pv)<option value="{{ $k }}">{{ __($pv[0]) }}</option>@endforeach</select>
                    <p class="rounded-xl px-3.5 py-2.5 text-[13px]" style="background:var(--info-soft)">{{ $notes[$p[5]] ?? '' }}</p>
                </div>
                <div class="grid gap-3 sm:grid-cols-[1fr_120px]">
                    <div class="flex flex-col gap-1.5"><label for="rl-h" class="text-[13px] font-semibold">{{ __('SMTP sunucusu') }}</label><input id="rl-h" wire:model.live.blur="host" class="np-input font-mono" autocomplete="off" spellcheck="false">{!! $err('host') !!}</div>
                    <div class="flex flex-col gap-1.5"><label for="rl-port" class="text-[13px] font-semibold">{{ __('Port') }}</label>
                        <select id="rl-port" wire:model="port" class="np-input font-mono">@foreach ([587, 465, 2525, 25] as $pt)<option value="{{ $pt }}">{{ $pt }}</option>@endforeach</select></div>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="flex flex-col gap-1.5"><label for="rl-u" class="text-[13px] font-semibold">{{ __('Kullanıcı adı') }}</label><input id="rl-u" wire:model="username" class="np-input font-mono" placeholder="{{ $p[3] }}" autocomplete="off" spellcheck="false">{!! $err('username') !!}</div>
                    <div class="flex flex-col gap-1.5"><label for="rl-pw" class="text-[13px] font-semibold">{{ $provider === 'gmail' ? __('Uygulama şifresi') : __('Parola') }}</label>
                        <input id="rl-pw" type="password" wire:model="password" class="np-input font-mono" autocomplete="new-password" placeholder="{{ ($cfg['has_password'] ?? false) && $host === ($cfg['host'] ?? '') && $username === ($cfg['username'] ?? '') ? __('kayıtlı parola korunur') : '' }}"></div>
                </div>
                {!! $err('password') !!}
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-[13px] font-semibold">{{ __('Hangi e-postalar?') }}</legend>
                    <label class="flex cursor-pointer items-start gap-2.5 text-sm"><input type="radio" wire:model.live="scope" value="all" class="mt-1"><span>{{ __('Sunucudan çıkan tüm e-posta') }}</span></label>
                    <label class="flex cursor-pointer items-start gap-2.5 text-sm"><input type="radio" wire:model.live="scope" value="domains" class="mt-1"><span>{{ __('Yalnızca seçtiğim alan adları (diğerleri doğrudan gider)') }}</span></label>
                    @if ($scope === 'domains')
                        <div class="ml-6 flex max-h-44 flex-col gap-1.5 overflow-y-auto rounded-xl border p-3" style="border-color:var(--border)">
                            @forelse ($mailDomains as $d)
                                <label class="flex items-center gap-2 font-mono text-[13px]"><input type="checkbox" wire:model="domains" value="{{ $d }}">{{ $d }}</label>
                            @empty
                                <p class="text-[13px] np-muted">{{ __('Henüz e-posta alan adı yok.') }}</p>
                            @endforelse
                        </div>
                        {!! $err('domains') !!}
                    @endif
                </fieldset>
                @if ($spf)
                    <div class="rounded-xl px-3.5 py-2.5 text-[13px]" style="background:var(--surface-2)">
                        <p class="font-semibold">{{ __('SPF kaydı') }}</p>
                        <p class="mt-0.5 np-muted">{{ __('Gönderen alan adlarının SPF kaydına bu servisi ekle, yoksa alıcılar iletiyi şüpheli sayar. Örnek:') }}</p>
                        <p class="mt-1 break-all font-mono">v=spf1 mx a {{ $spf }} ~all</p>
                    </div>
                @endif

                @if ($on)
                    <div class="flex flex-col gap-2 border-t pt-4" style="border-color:var(--border)">
                        <label for="rl-to" class="text-[13px] font-semibold">{{ __('Deneme iletisi gönder') }} <span class="font-normal np-muted">{{ __('(kayıtlı ayarla)') }}</span></label>
                        <div class="flex gap-2"><input id="rl-to" type="email" wire:model="testTo" class="np-input min-w-0 flex-1" placeholder="{{ __('ornek@gmail.com') }}">
                            <button type="button" wire:click="sendTest" wire:loading.attr="disabled" wire:target="sendTest" class="np-btn !h-11 shrink-0"><span wire:loading.remove wire:target="sendTest">{{ __('Gönder') }}</span><span wire:loading wire:target="sendTest">{{ __('Gönderiliyor…') }}</span></button></div>
                        {!! $err('testTo') !!}
                        @if ($test)
                            @php $st = $test['status'] ?? ''; @endphp
                            <p class="rounded-xl px-3.5 py-2.5 text-[13px]" style="background:{{ $st === 'sent' ? 'var(--success-soft)' : ($st === 'pending' ? 'var(--info-soft)' : 'var(--accent-soft)') }}">
                                @switch($st)
                                    @case('sent') {{ __('Gönderildi. Servisin yanıtı:') }} @break
                                    @case('pending') {{ __('Kuyruğa alındı; sonuç henüz günlükte yok. Birkaç dakika içinde gelmezse Kuyruk\'a bak.') }} @break
                                    @case('deferred') {{ __('Servis şimdilik kabul etmedi, yeniden denenecek:') }} @break
                                    @case('bounced') {{ __('Servis reddetti:') }} @break
                                    @default {{ __('Gönderilemedi:') }}
                                @endswitch
                                <span class="break-all font-mono">{{ $test['detail'] ?? '' }}</span>
                                @if (! empty($test['from']))<span class="mt-1 block np-muted">{{ __('Gönderen: :f', ['f' => $test['from']]) }}</span>@endif
                            </p>
                        @endif
                    </div>
                @endif

                <div class="flex justify-end gap-2.5">
                    <button type="button" wire:click="$set('open', false)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">{{ __('Dene ve kaydet') }}</span><span wire:loading wire:target="save">{{ __('Bağlanılıyor…') }}</span></button>
                </div>
            </form>
        </div>
    @endif
</section>
