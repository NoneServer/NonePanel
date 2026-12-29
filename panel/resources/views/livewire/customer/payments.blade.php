@php
    $cur = $data['currency'] ?? 'TRY';
    $M = fn ($v) => \App\Services\Billing::money((int) $v, $cur);
    $rate = rtrim(rtrim(number_format(($data['vat_rate'] ?? 0) / 100, 2, ',', ''), '0'), ',');
    $st = ['pending' => ['np-badge-warn', __('Ödeme bekliyor')], 'paid' => ['np-badge-warn', __('Ödendi')], 'completed' => ['np-badge-ok', __('Tamamlandı')], 'failed' => ['np-badge-accent', __('Başarısız')], 'cancelled' => ['np-badge-off', __('İptal')]];
    $exp = ! empty($data['expires_at']) ? \Illuminate\Support\Carbon::parse($data['expires_at']) : null;
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Ödemeler') }}</h1>
        <p class="mt-1.5 text-[15px] np-muted">{{ __('Barındırma süreni uzat, geçmiş ödemelerini ve makbuzlarını gör.') }}</p>
    </section>
    @if ($me->status !== 'active')
        <div class="np-card text-[14px]" role="alert" style="border-color:var(--warning)"><b>{{ __('Hesabın süresi dolduğu için askıda.') }}</b> {{ __('Süreyi uzattığında siten ve panelin hemen yeniden açılır.') }}</div>
    @endif
    @if ($error)
        <div class="np-card text-[14px]" style="color:var(--accent-text)">{{ $error }}</div>
    @else
        <section class="np-card flex flex-col gap-4 !p-6" aria-labelledby="pay-renew">
            <div class="flex flex-wrap items-center gap-3"><h2 id="pay-renew" class="text-lg font-bold">{{ __('Süreyi uzat') }}</h2>
                <span class="text-[13px] np-muted">{{ $data['package'] ?? '' }}@if ($exp) · {{ __('Bitiş: :t', ['t' => $exp->translatedFormat('j F Y')]) }}@endif</span></div>
            @if (empty($data['enabled']))
                <p class="text-[14px] np-muted">{{ __('Çevrimiçi ödeme bu hesap için açık değil. Süre uzatmak için hizmet sağlayıcınla görüş.') }}</p>
            @else
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($data['options'] as $per => $q)
                        <div class="flex flex-col gap-3 rounded-2xl border p-4" style="border-color:var(--border);background:var(--surface-2)">
                            <div class="text-[13px] font-semibold np-muted">{{ $per === 'yearly' ? __('1 yıl uzat') : __('1 ay uzat') }}</div>
                            <dl class="grid grid-cols-[1fr_auto] gap-y-1 text-[13px]">
                                <dt class="np-muted">{{ __('Bedel (KDV hariç)') }}</dt><dd class="text-right font-mono">{{ $M($q['net']) }}</dd>
                                <dt class="np-muted">{{ __('KDV (%:r)', ['r' => $rate]) }}</dt><dd class="text-right font-mono">{{ $M($q['vat']) }}</dd>
                                <dt class="font-bold">{{ __('Toplam') }}</dt><dd class="text-right font-mono text-[16px] font-bold">{{ $M($q['total']) }}</dd>
                            </dl>
                            <button type="button" wire:click="renew('{{ $per }}')" wire:loading.attr="disabled" class="np-btn np-btn-primary">{{ __('Öde ve uzat') }}</button>
                        </div>
                    @endforeach
                </div>
                <p class="text-[12px] np-muted">{{ __('Ödeme, ödeme kuruluşunun güvenli sayfasında alınır; kart bilgin bu panele girilmez. Süre, mevcut bitiş tarihinin üstüne eklenir.') }}</p>
            @endif
        </section>

        <section class="np-card flex flex-col gap-3 !p-6" aria-labelledby="pay-hist">
            <h2 id="pay-hist" class="text-lg font-bold">{{ __('Geçmiş') }}</h2>
            @forelse ($data['orders'] ?? [] as $o)
                <div class="flex flex-wrap items-center gap-3 border-b py-2.5 text-[13.5px]" style="border-color:var(--border)" wire:key="po-{{ $o['number'] }}">
                    <span class="font-mono">{{ $o['number'] }}</span>
                    <span class="np-muted">{{ \Illuminate\Support\Carbon::parse($o['created_at'])->timezone(config('app.timezone'))->translatedFormat('j M Y') }}</span>
                    <span>{{ $o['kind'] === 'renew' ? __('Yenileme') : __('Yeni hesap') }} · {{ $o['period'] === 'yearly' ? __('yıllık') : __('aylık') }}</span>
                    <span class="np-badge {{ $st[$o['status']][0] ?? '' }}">{{ $st[$o['status']][1] ?? $o['status'] }}</span>
                    <span class="flex-1"></span>
                    <span class="font-mono font-semibold">{{ \App\Services\Billing::money((int) $o['total'], $o['currency']) }}</span>
                    @if ($o['receipt'])<a href="{{ $o['receipt'] }}" target="_blank" rel="noopener" class="np-btn !py-1.5 text-[13px]">{{ __('Makbuz') }}</a>
                    @elseif ($o['status'] === 'pending')<a href="{{ $o['url'] }}" class="np-btn np-btn-primary !py-1.5 text-[13px]">{{ __('Ödemeye devam et') }}</a>@endif
                </div>
            @empty
                <p class="text-[14px] np-muted">{{ __('Henüz ödeme yok.') }}</p>
            @endforelse
        </section>
    @endif
</div>
