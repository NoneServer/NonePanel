@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $tabs = ['general' => __('Genel'), 'methods' => __('Ödeme yöntemleri'), 'company' => __('Firma bilgileri'), 'terms' => __('Sözleşmeler')];
    $lbl = 'text-[12px] font-semibold np-muted';
    $saved = fn ($k) => ! empty($has[$k]) ? __('kayıtlı — değiştirmek için yenisini yaz') : '';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Faturalama ayarları') }}</h1>
        <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Paket fiyatlarını Paketler sayfasında girersin. Burada KDV, ödeme yöntemleri, firma bilgileri ve sözleşmeler ayarlanır. Kart bilgisi bu sunucuya hiç gelmez; ödeme, ödeme kuruluşunun sayfasında alınır.') }}</p>
    </section>
    @unless (\App\Services\Alerts::mailConfigured())
        <div class="np-card flex items-center gap-3 !py-4 text-[14px]" style="border-color:var(--warning)"><span style="color:var(--warning)"><x-icon name="alert" :size="20" /></span>
            <p>{{ __('SMTP sunucusu girilmediği için müşterilere sipariş, ödeme ve hesap açılış e-postaları gitmiyor; sana da e-posta bildirimi gelmiyor.') }} <a href="{{ route('notifications.settings') }}" wire:navigate class="font-semibold underline">{{ __('E-posta ayarları') }}</a></p></div>
    @endunless
    <form wire:submit="save" class="flex flex-col gap-5">
        <div role="tablist" class="flex flex-wrap gap-1.5">
            @foreach ($tabs as $k => $l)<button type="button" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $k }}')" class="np-btn !py-2 text-[13px] {{ $tab === $k ? 'np-btn-primary' : '' }}">{{ $l }}</button>@endforeach
        </div>

        @if ($tab === 'general')
        <section class="np-card grid gap-4 !p-6 sm:grid-cols-2">
            <label class="flex items-center gap-2.5 text-[14px] font-semibold sm:col-span-2"><input type="checkbox" wire:model="s.enabled"> {{ __('Faturalama açık (sipariş sayfası ve müşteri panelinde Ödemeler)') }}</label>
            <div class="flex flex-col gap-1.5"><label for="b-cur" class="{{ $lbl }}">{{ __('Para birimi') }}</label><select id="b-cur" wire:model="s.currency" class="np-input">@foreach (['TRY' => 'TRY (₺)', 'USD' => 'USD ($)', 'EUR' => 'EUR (€)', 'GBP' => 'GBP (£)'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
            <div class="flex flex-col gap-1.5"><label for="b-vat" class="{{ $lbl }}">{{ __('KDV oranı (%)') }}</label><input id="b-vat" wire:model="vat" inputmode="decimal" class="np-input font-mono">{!! $err('vat') !!}</div>
            <fieldset class="flex flex-col gap-2 sm:col-span-2"><legend class="{{ $lbl }} mb-1">{{ __('Fiyatlar nasıl girilir?') }}</legend>
                <label class="flex items-start gap-2.5 text-[13.5px]"><input type="radio" wire:model="s.price_mode" value="excl" class="mt-1"><span><b>{{ __('KDV hariç') }}</b> <span class="np-muted">{{ __('— paket fiyatına KDV ayrıca eklenir; sipariş sayfasında "fiyat + KDV" gösterilir (önerilen).') }}</span></span></label>
                <label class="flex items-start gap-2.5 text-[13.5px]"><input type="radio" wire:model="s.price_mode" value="incl" class="mt-1"><span><b>{{ __('KDV dahil') }}</b> <span class="np-muted">{{ __('— paket fiyatı KDV dahildir; KDV tutarı ondan ayrılarak gösterilir.') }}</span></span></label>
                <p class="text-[12px] np-muted">{{ __('Her iki durumda da ödeme ekranında, makbuzda ve e-postada ara toplam, KDV ve toplam ayrı satırlarda gösterilir.') }}</p></fieldset>
            <div class="flex flex-col gap-1.5"><label for="b-pre" class="{{ $lbl }}">{{ __('Sipariş numarası öneki') }}</label><input id="b-pre" wire:model="s.order_prefix" maxlength="6" class="np-input font-mono uppercase">{!! $err('s.order_prefix') !!}</div>
            <div class="flex flex-col gap-1.5 sm:col-span-2"><span class="{{ $lbl }}">{{ __('Sipariş sayfası') }}</span><x-copy-field :value="$shopUrl" label="" /><p class="text-[12px] np-muted">{{ __('Kendi sitenden bu adrese bağlantı verebilirsin. Kendi sitende sipariş almak istersen aynı işi API ile yapabilirsin (API anahtarları → orders yetkileri).') }}</p></div>
        </section>
        @elseif ($tab === 'methods')
        <section class="grid gap-4 lg:grid-cols-2">
            <div class="np-card flex flex-col gap-3 !p-6">
                <div class="flex items-center gap-2"><h2 class="text-lg font-bold">iyzico</h2>@if (in_array('iyzico', $methods, true))<span class="np-badge np-badge-ok">{{ __('kullanımda') }}</span>@endif</div>
                <label class="flex items-center gap-2.5 text-[13.5px] font-semibold"><input type="checkbox" wire:model="s.iyzico.enabled"> {{ __('Açık') }}</label>
                <label class="flex items-center gap-2.5 text-[13.5px]"><input type="checkbox" wire:model="s.iyzico.sandbox"> {{ __('Test ortamı (sandbox)') }}</label>
                <div class="flex flex-col gap-1.5"><label for="iy-k" class="{{ $lbl }}">{{ __('API anahtarı') }}</label><input id="iy-k" wire:model="s.iyzico.api_key" class="np-input font-mono" autocomplete="off">{!! $err('s.iyzico.api_key') !!}</div>
                <div class="flex flex-col gap-1.5"><label for="iy-s" class="{{ $lbl }}">{{ __('Gizli anahtar') }}</label><input id="iy-s" type="password" wire:model="s.iyzico.secret_key" class="np-input font-mono" autocomplete="new-password" placeholder="{{ $saved('iyzico_secret_key') }}"></div>
                <p class="text-[12px] np-muted">{{ __('Kartla ödeme iyzico\'nun sayfasında alınır, tek çekim. Ek ayar gerekmez; sonuç iyzico\'dan imzalı istekle doğrulanır.') }}</p>
            </div>
            <div class="np-card flex flex-col gap-3 !p-6">
                <div class="flex items-center gap-2"><h2 class="text-lg font-bold">PayTR</h2>@if (in_array('paytr', $methods, true))<span class="np-badge np-badge-ok">{{ __('kullanımda') }}</span>@endif</div>
                <label class="flex items-center gap-2.5 text-[13.5px] font-semibold"><input type="checkbox" wire:model="s.paytr.enabled"> {{ __('Açık') }}</label>
                <label class="flex items-center gap-2.5 text-[13.5px]"><input type="checkbox" wire:model="s.paytr.test"> {{ __('Test modu') }}</label>
                <div class="flex flex-col gap-1.5"><label for="pt-i" class="{{ $lbl }}">{{ __('Mağaza no (merchant_id)') }}</label><input id="pt-i" wire:model="s.paytr.merchant_id" class="np-input font-mono" autocomplete="off">{!! $err('s.paytr.merchant_id') !!}</div>
                <div class="flex flex-col gap-1.5"><label for="pt-k" class="{{ $lbl }}">{{ __('Mağaza parolası (merchant_key)') }}</label><input id="pt-k" type="password" wire:model="s.paytr.merchant_key" class="np-input font-mono" autocomplete="new-password" placeholder="{{ $saved('paytr_merchant_key') }}"></div>
                <div class="flex flex-col gap-1.5"><label for="pt-s" class="{{ $lbl }}">{{ __('Mağaza gizli anahtarı (merchant_salt)') }}</label><input id="pt-s" type="password" wire:model="s.paytr.merchant_salt" class="np-input font-mono" autocomplete="new-password" placeholder="{{ $saved('paytr_merchant_salt') }}"></div>
                <x-copy-field :value="$paytrNotify" :label="__('PayTR mağaza panelinde Ayarlar → Bildirim URL')" />
            </div>
            <div class="np-card flex flex-col gap-3 !p-6">
                <div class="flex items-center gap-2"><h2 class="text-lg font-bold">Stripe</h2>@if (in_array('stripe', $methods, true))<span class="np-badge np-badge-ok">{{ __('kullanımda') }}</span>@endif</div>
                <label class="flex items-center gap-2.5 text-[13.5px] font-semibold"><input type="checkbox" wire:model="s.stripe.enabled"> {{ __('Açık') }}</label>
                <div class="flex flex-col gap-1.5"><label for="st-k" class="{{ $lbl }}">{{ __('Gizli anahtar (sk_…)') }}</label><input id="st-k" type="password" wire:model="s.stripe.secret_key" class="np-input font-mono" autocomplete="new-password" placeholder="{{ $saved('stripe_secret_key') }}">{!! $err('s.stripe.secret_key') !!}</div>
                <div class="flex flex-col gap-1.5"><label for="st-w" class="{{ $lbl }}">{{ __('Webhook gizli anahtarı (whsec_…, isteğe bağlı)') }}</label><input id="st-w" type="password" wire:model="s.stripe.webhook_secret" class="np-input font-mono" autocomplete="new-password" placeholder="{{ $saved('stripe_webhook_secret') }}">{!! $err('s.stripe.webhook_secret') !!}</div>
                <x-copy-field :value="$stripeHook" :label="__('Stripe webhook adresi (olay: checkout.session.completed)')" />
            </div>
            <div class="np-card flex flex-col gap-3 !p-6">
                <div class="flex items-center gap-2"><h2 class="text-lg font-bold">{{ __('Havale / EFT') }}</h2>@if (in_array('bank', $methods, true))<span class="np-badge np-badge-ok">{{ __('kullanımda') }}</span>@endif</div>
                <label class="flex items-center gap-2.5 text-[13.5px] font-semibold"><input type="checkbox" wire:model="s.bank.enabled"> {{ __('Açık') }}</label>
                <div class="flex flex-col gap-1.5"><label for="bk-h" class="{{ $lbl }}">{{ __('Alıcı adı') }}</label><input id="bk-h" wire:model="s.bank.holder" class="np-input"></div>
                <div class="flex flex-col gap-1.5"><label for="bk-b" class="{{ $lbl }}">{{ __('Banka') }}</label><input id="bk-b" wire:model="s.bank.bank" class="np-input"></div>
                <div class="flex flex-col gap-1.5"><label for="bk-i" class="{{ $lbl }}">IBAN</label><input id="bk-i" wire:model="s.bank.iban" class="np-input font-mono uppercase">{!! $err('s.bank.iban') !!}</div>
                <div class="flex flex-col gap-1.5"><label for="bk-n" class="{{ $lbl }}">{{ __('Müşteriye not (isteğe bağlı)') }}</label><input id="bk-n" wire:model="s.bank.note" maxlength="300" class="np-input"></div>
                <p class="text-[12px] np-muted">{{ __('Havale siparişini, ödemeyi hesabında gördükten sonra Siparişler sayfasında "Ödendi olarak işaretle" ile onaylarsın.') }}</p>
            </div>
        </section>
        @elseif ($tab === 'company')
        <section class="np-card grid gap-4 !p-6 sm:grid-cols-2">
            <p class="text-[13px] np-muted sm:col-span-2">{{ __('Makbuzda, sipariş sayfasında ve sözleşmelerde satıcı bilgisi olarak görünür.') }}</p>
            @foreach (['name' => __('Ünvan / ad soyad'), 'tax_office' => __('Vergi dairesi'), 'tax_no' => __('Vergi no / TC'), 'mersis' => __('MERSİS no (isteğe bağlı)'), 'phone' => __('Telefon'), 'email' => __('E-posta')] as $k => $l)
                <div class="flex flex-col gap-1.5"><label for="co-{{ $k }}" class="{{ $lbl }}">{{ $l }}</label><input id="co-{{ $k }}" wire:model="s.company.{{ $k }}" class="np-input">{!! $err('s.company.'.$k) !!}</div>
            @endforeach
            <div class="flex flex-col gap-1.5 sm:col-span-2"><label for="co-a" class="{{ $lbl }}">{{ __('Adres') }}</label><textarea id="co-a" wire:model="s.company.address" rows="2" class="np-input"></textarea></div>
        </section>
        @else
        <section class="np-card flex flex-col gap-4 !p-6">
            <p class="text-[13px] np-muted">{{ __('Sipariş sırasında müşteri bu metinleri onaylar. Metinleri hukuki danışmanına hazırlatmanı öneririz; panel örnek metin içermez. İngilizcesi boşsa Türkçesi gösterilir.') }}</p>
            <div class="flex gap-1.5">@foreach (['tr' => 'Türkçe', 'en' => 'English'] as $k => $l)<button type="button" wire:click="$set('termsLang', '{{ $k }}')" class="np-btn !py-1.5 text-[13px] {{ $termsLang === $k ? 'np-btn-primary' : '' }}">{{ $l }}</button>@endforeach</div>
            @foreach (['preinfo' => __('Ön bilgilendirme formu'), 'distance' => __('Mesafeli satış sözleşmesi'), 'privacy' => __('Gizlilik Politikası (KVKK aydınlatma metni)')] as $k => $l)
                @php $eid = 'tm-'.$termsLang.'-'.$k; @endphp
                <div class="flex flex-col gap-1.5" wire:key="t-{{ $termsLang }}-{{ $k }}"><label for="{{ $eid }}" class="{{ $lbl }}">{{ $l }}</label>
                    <x-md-editor :id="$eid" :model="'s.terms.'.$termsLang.'.'.$k" :rows="10" :label="$l"
                        :preview="($previewing[$eid] ?? false) ? (\App\Support\SafeMarkdown::html($s['terms'][$termsLang][$k] ?? '') ?: '<p>'.e(__('Bu metin henüz eklenmedi.')).'</p>') : false" /></div>
            @endforeach
            <p class="text-[12px] np-muted">{{ __('Düğmelerle kalın, başlık, liste ve bağlantı ekleyebilirsin; metin sipariş sayfasında biçimli görünür. HTML kodu çalıştırılmaz.') }}</p>
        </section>
        @endif

        <div class="flex flex-wrap items-end gap-3">
            <div class="flex flex-col gap-1.5"><label for="b-otp" class="{{ $lbl }}">{{ __('İki adımlı doğrulama kodu (ödeme yöntemi ya da anahtar değiştiyse)') }}</label>
                <input id="b-otp" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="np-input max-w-[220px] font-mono text-lg tracking-[6px]">{!! $err('otp') !!}</div>
            <button type="submit" class="np-btn np-btn-primary">{{ __('Kaydet') }}</button>
        </div>
    </form>
</div>
