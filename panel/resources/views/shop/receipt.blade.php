@php $M = fn ($v) => \App\Services\Billing::money($v, $o->currency); $c = $s['company']; $cu = $o->customer; $rate = rtrim(rtrim(number_format($o->vat_rate / 100, 2, ',', ''), '0'), ','); @endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" data-theme="light">
<head><x-head :title="__('Ödeme makbuzu :n', ['n' => $o->number])" /></head>
<body class="font-sans antialiased" style="background:#fff;color:#16141F">
<main class="mx-auto max-w-[720px] p-8">
    <div class="flex items-start justify-between gap-6">
        <div><div class="text-[20px] font-bold">{{ $c['name'] ?: \App\Support\Brand::get('name') }}</div>
            <div class="mt-1 flex flex-col text-[12.5px]" style="color:#5E5A6E">
                @if ($c['address'])<span>{{ $c['address'] }}</span>@endif
                @if ($c['tax_office'] || $c['tax_no'])<span>{{ __('Vergi dairesi') }}: {{ $c['tax_office'] }} · {{ __('Vergi no') }}: {{ $c['tax_no'] }}</span>@endif
                @if ($c['mersis'])<span>MERSİS: {{ $c['mersis'] }}</span>@endif
                @if ($c['phone'] || $c['email'])<span>{{ $c['phone'] }}@if ($c['phone'] && $c['email']) · @endif{{ $c['email'] }}</span>@endif
            </div></div>
        <div class="text-right"><div class="text-[18px] font-bold">{{ __('Ödeme makbuzu') }}</div><div class="mt-1 font-mono text-[13px]">{{ $o->number }}</div><div class="text-[12.5px]" style="color:#5E5A6E">{{ $o->paid_at?->timezone(config('app.timezone'))->translatedFormat('j F Y H:i') }}</div></div>
    </div>
    <div class="mt-8 text-[13px]"><div class="font-semibold">{{ __('Müşteri') }}</div>
        <div>{{ $cu['name'] ?? '' }}@if (! empty($cu['company'])) · {{ $cu['company'] }}@endif</div>
        <div style="color:#5E5A6E">{{ $cu['address'] ?? '' }} {{ $cu['city'] ?? '' }} {{ $cu['country'] ?? '' }}@if (! empty($cu['tax_id'])) · {{ __('TC/VKN') }}: {{ $cu['tax_id'] }}@endif @if (! empty($cu['tax_office'])) · {{ $cu['tax_office'] }}@endif</div>
        <div style="color:#5E5A6E">{{ $cu['email'] ?? '' }}</div></div>
    <table class="mt-8 w-full text-[13.5px]">
        <thead><tr class="border-b text-left" style="border-color:#E7E5EE"><th class="py-2">{{ __('Açıklama') }}</th><th class="py-2 text-right">{{ __('Tutar') }}</th></tr></thead>
        <tbody>
            <tr class="border-b" style="border-color:#E7E5EE"><td class="py-2">{{ $o->package_name }} · {{ $o->period === 'yearly' ? __('Yıllık') : __('Aylık') }} {{ $o->kind === 'renew' ? __('yenileme') : __('barındırma') }}@if ($o->domain) ({{ $o->domain }})@endif</td><td class="py-2 text-right font-mono">{{ $M($o->net) }}</td></tr>
            <tr><td class="py-1.5 text-right" style="color:#5E5A6E">{{ __('KDV (%:r)', ['r' => $rate]) }}</td><td class="py-1.5 text-right font-mono">{{ $M($o->vat) }}</td></tr>
            <tr><td class="py-1.5 text-right font-bold">{{ __('Toplam') }}</td><td class="py-1.5 text-right font-mono font-bold">{{ $M($o->total) }}</td></tr>
        </tbody>
    </table>
    <p class="mt-6 text-[12.5px]" style="color:#5E5A6E">{{ __('Ödeme yöntemi') }}: {{ \App\Models\Order::METHODS[$o->method] ?? $o->method }}@if ($o->provider_ref && in_array($o->method, ['iyzico', 'paytr', 'stripe'], true)) · {{ __('İşlem no') }}: <span class="font-mono">{{ $o->provider_ref }}</span>@endif</p>
    <p class="mt-2 text-[12px]" style="color:#5E5A6E">{{ __('Bu belge ödeme makbuzudur, fatura yerine geçmez. Faturanız ayrıca düzenlenir.') }}</p>
    <p class="mt-6 print:hidden"><button type="button" class="np-btn" data-np-print>{{ __('Yazdır / PDF kaydet') }}</button></p>
</main>
@livewireScripts
</body>
</html>
