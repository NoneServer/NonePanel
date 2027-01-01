@props(['title' => null, 'wide' => false, 'refresh' => false])
{{-- Sipariş sayfası düzeni (0.1.7): müşteri portunun herkese açık kısmı; ışık/karanlık tema panelle aynı --}}
<!doctype html>
<html lang="{{ app()->getLocale() }}" data-theme="dark">
<head><x-head :title="$title" />@if ($refresh)<meta http-equiv="refresh" content="6">@endif<style>[x-cloak]{display:none!important}</style></head>
@php $bs = \App\Services\Billing::settings(); $seller = $bs['company']['name'] ?: (\App\Support\Brand::get('name') ?: 'NonePanel'); @endphp
<body class="min-h-screen font-sans antialiased" style="background:var(--bg);color:var(--text)">
<header class="border-b" style="border-color:var(--border);background:var(--side)">
    <div class="mx-auto flex max-w-[1080px] items-center gap-3 px-5 py-4">
        <a href="{{ route('u.shop') }}" class="flex items-center gap-3"><x-logo :size="32" invert /><span class="text-[17px] font-bold">{{ $seller }}</span></a>
        <span class="flex-1"></span>
        {{-- dil: Alpine/Livewire gerektirmeyen düz form (sipariş sayfaları Livewire yüklemez) --}}
        <form method="POST" action="{{ route('u.locale.set') }}" class="flex rounded-xl border p-1" style="border-color:var(--border)">
            @csrf<input type="hidden" name="to" value="{{ request()->getRequestUri() }}">
            @foreach (\App\Support\Locale::SUPPORTED as $code => $name)
                <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}" title="{{ $name }}" aria-label="{{ $name }}" class="rounded-lg px-2.5 py-1 font-mono text-[12px] font-bold" style="{{ app()->getLocale() === $code ? 'background:var(--surface-2)' : 'opacity:.6' }}">{{ strtoupper($code) }}</button>
            @endforeach
        </form>
        <a href="{{ route('u.login') }}" class="np-btn !py-2 text-[13px]">{{ __('Müşteri girişi') }}</a>
    </div>
</header>
<main class="mx-auto w-full {{ $wide ? 'max-w-[1080px]' : 'max-w-[760px]' }} px-5 py-10">{{ $slot }}</main>
<footer class="mx-auto max-w-[1080px] px-5 pb-10 text-[12.5px] np-muted">
    <div class="flex flex-wrap gap-x-5 gap-y-2 border-t pt-5" style="border-color:var(--border)">
        <span>{{ $seller }}@if ($bs['company']['address']) · {{ $bs['company']['address'] }}@endif</span>
        <a href="{{ route('u.shop.terms', 'mesafeli-satis') }}" class="hover:underline">{{ __('Mesafeli satış sözleşmesi') }}</a>
        <a href="{{ route('u.shop.terms', 'on-bilgilendirme') }}" class="hover:underline">{{ __('Ön bilgilendirme formu') }}</a>
        <a href="{{ route('u.shop.terms', 'gizlilik') }}" class="hover:underline">{{ __('Gizlilik Politikası') }}</a>
    </div>
</footer>
</body>
</html>
