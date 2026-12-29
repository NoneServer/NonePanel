<x-layouts.shop :title="__('Sipariş')">
    @php
        $incl = $s['price_mode'] === 'incl'; $rate = rtrim(rtrim(number_format($s['vat_rate'] / 100, 2, ',', ''), '0'), ',');
        $M = fn ($v) => \App\Services\Billing::money($v, $s['currency']);
        $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
        $mName = ['iyzico' => __('Kredi / banka kartı (iyzico)'), 'paytr' => __('Kredi / banka kartı (PayTR)'), 'stripe' => __('Kart (Stripe, yurt dışı)'), 'bank' => __('Havale / EFT')];
    @endphp
    <a href="{{ route('u.shop') }}" class="text-[13px] font-semibold" style="color:var(--accent-text)">← {{ __('Paketler') }}</a>
    <h1 class="mt-3 text-[28px] font-bold tracking-[-0.5px]">{{ $p->label() }} · {{ $period === 'yearly' ? __('Yıllık') : __('Aylık') }}</h1>

    <section class="np-card mt-6 !p-5" aria-label="{{ __('Tutar') }}">
        <dl class="grid grid-cols-[1fr_auto] gap-y-2 text-[14px]">
            <dt class="np-muted">{{ __('Paket bedeli (KDV hariç)') }}</dt><dd class="text-right font-mono">{{ $M($q['net']) }}</dd>
            <dt class="np-muted">{{ __('KDV (%:r)', ['r' => $rate]) }}</dt><dd class="text-right font-mono">{{ $M($q['vat']) }}</dd>
            <dt class="border-t pt-2 font-bold" style="border-color:var(--border)">{{ __('Ödenecek toplam') }}</dt><dd class="border-t pt-2 text-right font-mono text-[18px] font-bold" style="border-color:var(--border)">{{ $M($q['total']) }}</dd>
        </dl>
    </section>

    @if (! $methods)
        <div class="np-card mt-6 text-[14px]" style="color:var(--warning)">{{ __('Şu anda ödeme alınamıyor. Lütfen daha sonra yeniden dene.') }}</div>
    @else
    <form method="POST" action="{{ route('u.shop.store') }}" class="np-card mt-6 flex flex-col gap-5 !p-6">
        @csrf
        <input type="hidden" name="package" value="{{ $p->id }}"><input type="hidden" name="period" value="{{ $period }}">
        <div class="flex flex-col gap-2"><label for="o-dom" class="text-[13px] font-semibold">{{ __('Alan adı') }}</label>
            <input id="o-dom" name="domain" value="{{ old('domain') }}" required maxlength="253" class="np-input font-mono" placeholder="ornek.com" autocomplete="off">
            <p class="text-[12px] np-muted">{{ __('Sahibi olduğun alan adı. Hesap açılınca nameserver ya da A kaydını bu sunucuya yönlendirmen gerekir.') }}</p>{!! $err('domain') !!}</div>
        <fieldset class="grid gap-4 sm:grid-cols-2"><legend class="mb-2 text-[13px] font-bold">{{ __('Fatura bilgileri') }}</legend>
            <div class="flex flex-col gap-2"><label for="o-n" class="text-[13px] font-semibold">{{ __('Ad soyad') }}</label><input id="o-n" name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name" class="np-input">{!! $err('name') !!}</div>
            <div class="flex flex-col gap-2"><label for="o-c" class="text-[13px] font-semibold">{{ __('Firma (isteğe bağlı)') }}</label><input id="o-c" name="company" value="{{ old('company') }}" maxlength="160" autocomplete="organization" class="np-input"></div>
            <div class="flex flex-col gap-2"><label for="o-e" class="text-[13px] font-semibold">{{ __('E-posta') }}</label><input id="o-e" name="email" type="email" value="{{ old('email') }}" required maxlength="190" autocomplete="email" class="np-input">{!! $err('email') !!}</div>
            <div class="flex flex-col gap-2"><label for="o-p" class="text-[13px] font-semibold">{{ __('Telefon') }}</label><input id="o-p" name="phone" type="tel" value="{{ old('phone') }}" required maxlength="20" autocomplete="tel" class="np-input" placeholder="+90 5xx xxx xx xx">{!! $err('phone') !!}</div>
            <div class="flex flex-col gap-2 sm:col-span-2"><label for="o-a" class="text-[13px] font-semibold">{{ __('Adres') }}</label><input id="o-a" name="address" value="{{ old('address') }}" required maxlength="300" autocomplete="street-address" class="np-input">{!! $err('address') !!}</div>
            <div class="flex flex-col gap-2"><label for="o-ci" class="text-[13px] font-semibold">{{ __('Şehir') }}</label><input id="o-ci" name="city" value="{{ old('city') }}" required maxlength="60" autocomplete="address-level2" class="np-input">{!! $err('city') !!}</div>
            <div class="flex flex-col gap-2"><label for="o-co" class="text-[13px] font-semibold">{{ __('Ülke') }}</label><input id="o-co" name="country" value="{{ old('country', app()->getLocale() === 'en' ? '' : 'Türkiye') }}" required maxlength="60" autocomplete="country-name" class="np-input">{!! $err('country') !!}</div>
            <div class="flex flex-col gap-2"><label for="o-t" class="text-[13px] font-semibold">{{ __('TC kimlik ya da vergi no (isteğe bağlı)') }}</label><input id="o-t" name="tax_id" value="{{ old('tax_id') }}" inputmode="numeric" maxlength="11" class="np-input font-mono">{!! $err('tax_id') !!}</div>
            <div class="flex flex-col gap-2"><label for="o-to" class="text-[13px] font-semibold">{{ __('Vergi dairesi (isteğe bağlı)') }}</label><input id="o-to" name="tax_office" value="{{ old('tax_office') }}" maxlength="80" class="np-input"></div>
        </fieldset>
        <fieldset class="flex flex-col gap-2"><legend class="mb-2 text-[13px] font-bold">{{ __('Ödeme yöntemi') }}</legend>
            @foreach ($methods as $m)
                <label class="flex cursor-pointer items-center gap-3 rounded-xl border p-3" style="border-color:var(--border)"><input type="radio" name="method" value="{{ $m }}" @checked(old('method', $methods[0]) === $m) required><span class="text-[14px] font-semibold">{{ $mName[$m] }}</span></label>
            @endforeach
            {!! $err('method') !!}
        </fieldset>
        <label class="flex items-start gap-3 text-[13.5px]"><input type="checkbox" name="accept" value="1" class="mt-1" @checked(old('accept')) required>
            <span>{!! \App\Support\Locale::html(':a ve :b metinlerini okudum, kabul ediyorum. :c kapsamında bilgilendirildim.', [
                'a' => '<a href="'.e(route('u.shop.terms', 'on-bilgilendirme')).'" target="_blank" rel="noopener" class="font-semibold underline">'.e(__('Ön bilgilendirme formu')).'</a>',
                'b' => '<a href="'.e(route('u.shop.terms', 'mesafeli-satis')).'" target="_blank" rel="noopener" class="font-semibold underline">'.e(__('Mesafeli satış sözleşmesi')).'</a>',
                'c' => '<a href="'.e(route('u.shop.terms', 'gizlilik')).'" target="_blank" rel="noopener" class="font-semibold underline">'.e(__('Gizlilik ve kişisel verilerin korunması')).'</a>']) !!}</span></label>
        {!! $err('accept') !!}
        <button type="submit" class="np-btn np-btn-primary h-[50px] text-base">{{ __('Siparişi oluştur') }}</button>
        <p class="text-[12px] np-muted">{{ __('Kart bilgilerin bu sayfaya girilmez; ödeme, seçtiğin ödeme kuruluşunun güvenli sayfasında alınır.') }}</p>
    </form>
    @endif
</x-layouts.shop>
