@php
    $M = fn ($v) => \App\Services\Billing::money($v, $o->currency);
    $rate = rtrim(rtrim(number_format($o->vat_rate / 100, 2, ',', ''), '0'), ',');
    $back = request('sonuc');
    $waiting = $o->status === 'pending' && $back === 'tamam' || $o->status === 'paid' && ! $o->error;
    $mName = ['iyzico' => __('Kartla öde (iyzico)'), 'paytr' => __('Kartla öde (PayTR)'), 'stripe' => __('Kartla öde (Stripe)'), 'bank' => __('Havale / EFT ile öde')];
    $st = ['pending' => ['np-badge-warn', __('Ödeme bekliyor')], 'paid' => ['np-badge-warn', __('Ödendi, hazırlanıyor')], 'completed' => ['np-badge-ok', __('Tamamlandı')],
        'failed' => ['np-badge-accent', __('Başarısız')], 'cancelled' => ['np-badge-off', __('İptal edildi')]][$o->status];
@endphp
<x-layouts.shop :title="__('Sipariş :n', ['n' => $o->number])" :refresh="$waiting">
    <div class="flex flex-wrap items-center gap-3"><h1 class="text-[28px] font-bold tracking-[-0.5px]">{{ __('Sipariş :n', ['n' => $o->number]) }}</h1><span class="np-badge {{ $st[0] }}">{{ $st[1] }}</span></div>
    <p class="mt-1 text-[14px] np-muted">{{ $o->package_name }} · {{ $o->period === 'yearly' ? __('Yıllık') : __('Aylık') }}@if ($o->domain) · <span class="font-mono">{{ $o->domain }}</span>@endif</p>

    <section class="np-card mt-6 !p-5" aria-label="{{ __('Tutar') }}">
        <dl class="grid grid-cols-[1fr_auto] gap-y-2 text-[14px]">
            <dt class="np-muted">{{ __('Paket bedeli (KDV hariç)') }}</dt><dd class="text-right font-mono">{{ $M($o->net) }}</dd>
            <dt class="np-muted">{{ __('KDV (%:r)', ['r' => $rate]) }}</dt><dd class="text-right font-mono">{{ $M($o->vat) }}</dd>
            <dt class="border-t pt-2 font-bold" style="border-color:var(--border)">{{ __('Toplam') }}</dt><dd class="border-t pt-2 text-right font-mono text-[18px] font-bold" style="border-color:var(--border)">{{ $M($o->total) }}</dd>
        </dl>
    </section>

    @if (session('pay_error'))<div class="np-card mt-4 text-[14px]" role="alert" style="color:var(--accent-text)">{{ session('pay_error') }}</div>@endif

    @if ($o->status === 'pending')
        @if ($back === 'tamam')
            <div class="np-card mt-4 text-[14px]">{{ __('Ödemen işleniyor; ödeme kuruluşundan onay gelince bu sayfa kendiliğinden güncellenir.') }}</div>
        @elseif ($back === 'hata' || $o->error)
            <div class="np-card mt-4 text-[14px]" role="alert" style="color:var(--accent-text)">{{ $o->error ?: __('Ödeme tamamlanmadı. Yeniden deneyebilir ya da başka bir yöntem seçebilirsin.') }}</div>
        @endif
        @if ($o->method === 'bank' && in_array('bank', $methods, true))
            <section class="np-card mt-4 flex flex-col gap-3 !p-6">
                <h2 class="text-lg font-bold">{{ __('Havale / EFT bilgileri') }}</h2>
                <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-[14px]">
                    <dt class="np-muted">{{ __('Alıcı') }}</dt><dd>{{ $s['bank']['holder'] }}</dd>
                    <dt class="np-muted">{{ __('Banka') }}</dt><dd>{{ $s['bank']['bank'] }}</dd>
                    <dt class="np-muted">IBAN</dt><dd class="font-mono">{{ $s['bank']['iban'] }}</dd>
                    <dt class="np-muted">{{ __('Tutar') }}</dt><dd class="font-mono font-bold">{{ $M($o->total) }}</dd>
                    <dt class="np-muted">{{ __('Açıklama') }}</dt><dd class="font-mono font-bold">{{ $o->number }}</dd>
                </dl>
                @if ($s['bank']['note'])<p class="text-[13px] np-muted">{{ $s['bank']['note'] }}</p>@endif
                <p class="text-[13px] np-muted">{{ __('Açıklamaya sipariş numarasını yaz. Ödemen kontrol edilince hesabın açılır ve e-postana bilgi gelir; bu sayfayı yer imlerine ekleyebilirsin.') }}</p>
            </section>
        @endif
        <section class="mt-4 flex flex-col gap-2.5">
            @foreach ($methods as $m)
                @continue($m === 'bank' && $o->method === 'bank')
                <a href="{{ route('u.shop.pay', [$o->token, $m]) }}" class="np-btn {{ $m === ($o->method ?? $methods[0]) && $m !== 'bank' ? 'np-btn-primary' : '' }} h-[50px] justify-center text-base">{{ $mName[$m] }}</a>
            @endforeach
        </section>
    @elseif ($o->status === 'paid')
        <div class="np-card mt-4 text-[14px]">{{ $o->error ? __('Ödemen alındı. Hesabın hazırlanırken bir sorun çıktı; hizmet sağlayıcın bilgilendirildi ve en kısa sürede tamamlayacak.') : __('Ödemen alındı; hesabın hazırlanıyor. Sayfa birkaç saniye içinde güncellenir.') }}</div>
    @elseif ($o->status === 'completed')
        <section class="np-card mt-4 flex flex-col gap-4 !p-6">
            @if ($o->kind === 'renew')
                <h2 class="text-lg font-bold">{{ __('Süren uzatıldı') }}</h2>
                <p class="text-[14px]">{{ __(':d için yeni bitiş tarihi: :t', ['d' => $o->account?->domain ?? '', 't' => $o->account?->expires_at?->translatedFormat('j F Y') ?? '—']) }}</p>
            @else
                <h2 class="text-lg font-bold">{{ __('Hesabın hazır') }}</h2>
                <p class="text-[14px]">{{ __('Parolanı belirlemen için :e adresine tek kullanımlık bir bağlantı gönderdik. Gelen kutunda yoksa istenmeyen klasörüne bak.', ['e' => $o->customer['email'] ?? '']) }}</p>
                @if ($conn)
                    <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-[14px]">
                        <dt class="np-muted">{{ __('Müşteri paneli') }}</dt><dd class="font-mono break-all"><a href="{{ $conn['customer_panel'] }}" class="underline">{{ $conn['customer_panel'] }}</a></dd>
                        <dt class="np-muted">{{ __('Kullanıcı adı') }}</dt><dd class="font-mono">{{ $conn['sftp']['username'] }}</dd>
                        <dt class="np-muted">SFTP</dt><dd class="font-mono">{{ $conn['sftp']['host'] }} · {{ __('port') }} {{ $conn['sftp']['port'] }}</dd>
                        @if ($conn['nameservers'])<dt class="np-muted">{{ __('Nameserver') }}</dt><dd class="font-mono">{{ implode(' · ', $conn['nameservers']) }}</dd>@endif
                        @if (! empty($conn['mail']))<dt class="np-muted">{{ __('Webmail') }}</dt><dd class="font-mono">{{ $conn['mail']['webmail'] }}</dd>@endif
                    </dl>
                @endif
            @endif
        </section>
    @else
        <div class="np-card mt-4 text-[14px] np-muted">{{ $o->status === 'cancelled' ? __('Bu sipariş iptal edildi.') : ($o->error ?: __('Bu sipariş tamamlanamadı.')) }}</div>
    @endif

    @if (in_array($o->status, ['paid', 'completed'], true))
        <p class="mt-4 text-[13px]"><a href="{{ route('u.shop.receipt', $o->token) }}" target="_blank" rel="noopener" class="font-semibold underline">{{ __('Ödeme makbuzu') }}</a></p>
    @endif
</x-layouts.shop>
