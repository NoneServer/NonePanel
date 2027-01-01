<x-layouts.shop :title="__('Barındırma paketleri')" wide>
    @php $incl = $s['price_mode'] === 'incl'; $rate = rtrim(rtrim(number_format($s['vat_rate'] / 100, 2, ',', ''), '0'), ','); @endphp
    <h1 class="text-[32px] font-bold tracking-[-0.6px]">{{ __('Barındırma paketleri') }}</h1>
    <p class="mt-2 max-w-[640px] text-[15px] np-muted">{{ __('Paketini ve dönemini seç; ödeme onaylanınca hesabın kendiliğinden açılır ve parolanı belirleme bağlantısı e-postana gelir.') }}</p>
    @if ($packages->isEmpty())
        <div class="np-card mt-8 py-12 text-center np-muted">{{ __('Şu anda satışta paket yok.') }}</div>
    @else
    <div class="mt-8 grid gap-4" style="grid-template-columns:repeat(auto-fit,minmax(260px,1fr))">
        @foreach ($packages as $p)
            @php $L = $p->limits(); @endphp
            <article class="np-card flex flex-col gap-4 !p-6">
                <div><h2 class="text-xl font-bold">{{ $p->label() }}</h2>@if ($p->blurb())<p class="mt-1 text-[13.5px] np-muted">{{ $p->blurb() }}</p>@endif</div>
                <ul class="flex flex-col gap-1.5 text-[13.5px]">
                    <li class="flex justify-between"><span class="np-muted">{{ __('Disk') }}</span><span class="font-mono">{{ \App\Support\LimitHelp::fmt('disk_mb', $L['disk_mb']) }}</span></li>
                    <li class="flex justify-between"><span class="np-muted">RAM</span><span class="font-mono">{{ \App\Support\LimitHelp::fmt('memory_mb', $L['memory_mb']) }}</span></li>
                    <li class="flex justify-between"><span class="np-muted">CPU</span><span class="font-mono">{{ \App\Support\LimitHelp::fmt('cpu_percent', $L['cpu_percent']) }}</span></li>
                </ul>
                <div class="mt-auto flex flex-col gap-2.5">
                    @foreach (['monthly' => __('Aylık'), 'yearly' => __('Yıllık')] as $per => $lbl)
                        @php $price = \App\Services\Billing::price($p, $per); @endphp
                        @if ($price !== null)
                            @php $q = \App\Services\Billing::quote($price, $s); @endphp
                            <a href="{{ route('u.shop.form', ['paket' => $p->id, 'donem' => $per]) }}" class="flex items-center justify-between gap-3 rounded-2xl border p-3.5 transition hover:brightness-110" style="border-color:var(--border);background:var(--surface-2)">
                                <span><span class="block text-[12px] np-muted">{{ $lbl }}</span>
                                    <span class="font-mono text-[19px] font-bold">{{ \App\Services\Billing::money($incl ? $q['total'] : $q['net'], $s['currency']) }}</span>
                                    <span class="block text-[11.5px] np-muted">{{ $incl ? __('KDV dahil (%:r)', ['r' => $rate]) : __('+ %:r KDV · toplam :t', ['r' => $rate, 't' => \App\Services\Billing::money($q['total'], $s['currency'])]) }}</span></span>
                                <span class="np-btn np-btn-primary !py-2 text-[13px]">{{ __('Seç') }}</span>
                            </a>
                        @endif
                    @endforeach
                </div>
            </article>
        @endforeach
    </div>
    @endif
</x-layouts.shop>
