<!doctype html>
<html lang="tr" data-theme="dark">
<head><x-head :title="$title ?? null" /><style>[x-cloak]{display:none!important}</style></head>
<body class="min-h-screen font-sans antialiased" style="background:#0E0D16;color:#F4F3F8">
<div class="relative flex min-h-screen items-center justify-center overflow-hidden p-4 lg:justify-end lg:pr-[8vw]">
    <div aria-hidden="true" class="absolute inset-0" style="background-image:radial-gradient(rgba(255,255,255,.07) 1px,transparent 1px);background-size:28px 28px"></div>
    <svg aria-hidden="true" viewBox="0 0 760 760" class="absolute -left-40 -top-40 hidden w-[760px] lg:block"><circle cx="380" cy="380" r="300" fill="none" style="stroke:var(--signal,#F0353D)" stroke-width="64"/><circle cx="380" cy="380" r="200" fill="none" style="stroke:var(--signal,#F0353D)" stroke-width="2" opacity=".35"/><rect x="300" y="340" width="160" height="26" rx="13" fill="#fff"/><rect x="300" y="392" width="104" height="26" rx="13" fill="#fff" opacity=".45"/></svg>
    <div class="absolute bottom-24 left-24 hidden max-w-[520px] lg:block">
        @if ($customer ?? false)
            @if (\App\Support\Brand::get('customer_headline'))
                <div class="text-[52px] font-bold leading-[1.08] tracking-[-1.4px]">{{ \App\Support\Brand::get('customer_headline') }}</div>
                @if (\App\Support\Brand::get('customer_text'))<p class="mt-4 text-[17px] leading-relaxed" style="color:#B9B5CC">{{ \App\Support\Brand::get('customer_text') }}</p>@endif
            @else
            <div class="text-[52px] font-bold leading-[1.08] tracking-[-1.4px]">{!! \App\Support\Locale::html('Siten, :br tek panelde.', ['br' => '<br>']) !!}</div>
            <p class="mt-4 text-[17px] leading-relaxed" style="color:#B9B5CC">{{ __('Alan adların, veritabanların, SSL sertifikaların ve yedeklerin tek yerden.') }}</p>
            @endif
        @else
        <div class="text-[52px] font-bold leading-[1.08] tracking-[-1.4px]">{!! \App\Support\Locale::html('Sunucun, :br senin kuralların.', ['br' => '<br>']) !!}</div>
        <p class="mt-4 text-[17px] leading-relaxed" style="color:#B9B5CC">{{ __('Her hesap kendi kafesinde. Her işlem kayıt altında. NoneCore yalnızca izin verdiğin işlemi yapar.') }}</p>
        @endif
    </div>
    <div class="np-rise relative w-full max-w-[440px] rounded-[28px] border p-8 sm:p-10" style="background:rgba(23,21,31,.9);border-color:rgba(255,255,255,.1);box-shadow:0 40px 120px rgba(0,0,0,.5)">
        <div class="mb-8 flex items-center gap-3"><x-logo :size="40" invert /><x-wordmark :size="22" /></div>
        {{ $slot }}
    </div>
</div>
@livewireScripts
</body>
</html>
