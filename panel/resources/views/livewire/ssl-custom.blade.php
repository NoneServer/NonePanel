{{-- Ücretli / kurumsal sertifika kurulumu (karar #142) --}}
<div>
@if ($open)
    @php $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : ''; @endphp
    <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[6vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="ssl-own">
        <div role="dialog" aria-modal="true" aria-labelledby="so-title" class="np-rise w-full max-w-[720px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
            <h2 id="so-title" class="text-xl font-bold">{{ __('Kendi sertifikanı kur') }}</h2>
            <p class="mt-1 text-sm np-muted">{{ $scope === 'panel' ? __('Panelin adresi (:d) için başka bir firmadan aldığın sertifika (ör. OV, EV ya da joker).', ['d' => gethostname()]) : __(':d için başka bir firmadan aldığın sertifika (ör. OV, EV ya da joker). Bu sertifika otomatik yenilenmez; süresi dolmadan yenisini firmadan alıp buradan kurarsın.', ['d' => $domain]) }}</p>

            @if ($warnings)
                <div class="mt-5 rounded-2xl p-4 text-sm" style="background:var(--warning-soft)">
                    <div class="font-semibold">{{ __('Sertifika kuruldu, ancak:') }}</div>
                    <ul class="mt-1 list-disc pl-5">@foreach ($warnings as $w)<li>{{ $w }}</li>@endforeach</ul>
                </div>
                <div class="mt-6 flex justify-end"><button type="button" wire:click="close" class="np-btn np-btn-primary">{{ __('Tamam') }}</button></div>
            @else
                {{-- 1. adım: CSR --}}
                <section class="np-step mt-5">
                    <div class="np-step-n">1</div>
                    <div class="min-w-0 flex-1">
                        <h3 class="font-semibold">{{ __('Sertifika firmasına CSR ver') }}</h3>
                        <p class="text-[13px] np-muted">{{ __('Firma sertifikayı üretmek için bir CSR (imzalama isteği) ister. Özel anahtar bu sunucuda üretilir ve sunucudan çıkmaz. Sertifikanı zaten aldıysan ve özel anahtarın elindeyse bu adımı atla.') }}</p>
                        @if ($csr)
                            <div class="mt-3 flex flex-col gap-2">
                                <textarea readonly rows="6" class="np-input !h-auto py-2.5 font-mono !text-[11px] leading-snug">{{ $csr }}</textarea>
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" x-data x-on:click="$copy($el.dataset.v)" data-v="{{ $csr }}" class="np-btn !h-9 !py-0 text-[13px]"><x-icon name="copy" :size="14" />&nbsp;{{ __('CSR\'yi kopyala') }}</button>
                                    <button type="button" wire:click="$set('csr', '')" class="np-btn !h-9 !py-0 text-[13px]">{{ __('Yeni CSR oluştur') }}</button>
                                </div>
                                <p class="text-[12px] np-muted">{{ __('Bu CSR için özel anahtar sunucuda bekliyor; sertifikayı yüklerken anahtar istenmez.') }}</p>
                            </div>
                        @else
                            <div class="mt-3 grid gap-2.5 sm:grid-cols-3">
                                <input wire:model="f.country" maxlength="2" class="np-input !h-11 uppercase" placeholder="TR" aria-label="{{ __('Ülke kodu') }}">
                                <input wire:model="f.state" maxlength="64" class="np-input !h-11" placeholder="{{ __('İl (ör. İstanbul)') }}" aria-label="{{ __('İl') }}">
                                <input wire:model="f.city" maxlength="64" class="np-input !h-11" placeholder="{{ __('İlçe') }}" aria-label="{{ __('İlçe') }}">
                                <input wire:model="f.org" maxlength="64" class="np-input !h-11 sm:col-span-2" placeholder="{{ __('Kurum adı (OV/EV için)') }}" aria-label="{{ __('Kurum adı') }}">
                                <input wire:model="f.unit" maxlength="64" class="np-input !h-11" placeholder="{{ __('Birim (isteğe bağlı)') }}" aria-label="{{ __('Birim') }}">
                                <input wire:model="f.email" maxlength="190" class="np-input !h-11 sm:col-span-2" placeholder="{{ __('E-posta (isteğe bağlı)') }}" aria-label="{{ __('E-posta') }}">
                                @if ($scope === 'site' && ! str_starts_with($domain, '*.'))<label class="flex items-center gap-2 text-[13px]"><input type="checkbox" wire:model="f.www">{{ __('www için de') }}</label>@endif
                            </div>
                            {!! $err('csr') !!}{!! $err('f.country') !!}{!! $err('f.email') !!}
                            <button type="button" wire:click="makeCsr" wire:loading.attr="disabled" wire:target="makeCsr" class="np-btn mt-3 !h-10 !py-0 text-[13px]">{{ __('CSR oluştur') }}</button>
                        @endif
                    </div>
                </section>

                {{-- 2. adım: sertifika --}}
                <form wire:submit="install" class="np-step mt-4">
                    <div class="np-step-n">2</div>
                    <div class="flex min-w-0 flex-1 flex-col gap-3">
                        <div><h3 class="font-semibold">{{ __('Firmadan gelen sertifikayı yapıştır') }}</h3>
                            <p class="text-[13px] np-muted">{{ __('Dosyaları metin düzenleyiciyle açıp -----BEGIN … ile başlayan içeriği olduğu gibi yapıştır.') }}</p></div>
                        <div class="flex flex-col gap-1.5"><label for="so-c" class="text-[12px] font-semibold np-muted">{{ __('Sertifika (.crt)') }}</label>
                            <textarea id="so-c" wire:model="cert" rows="4" class="np-input !h-auto py-2.5 font-mono !text-[11px]" spellcheck="false" placeholder="-----BEGIN CERTIFICATE-----"></textarea>{!! $err('cert') !!}</div>
                        <div class="flex flex-col gap-1.5"><label for="so-ch" class="text-[12px] font-semibold np-muted">{{ __('Ara sertifikalar (CA bundle / zincir)') }}</label>
                            <textarea id="so-ch" wire:model="chain" rows="3" class="np-input !h-auto py-2.5 font-mono !text-[11px]" spellcheck="false" placeholder="-----BEGIN CERTIFICATE-----"></textarea></div>
                        @if ($csr)
                            <label class="flex items-center gap-2 text-[13px]"><input type="checkbox" wire:model.live="haveKey">{{ __('Bu sertifikanın anahtarı başka (anahtarı ben yapıştıracağım)') }}</label>
                        @endif
                        @if (! $csr || $haveKey)
                            <div class="flex flex-col gap-1.5"><label for="so-k" class="text-[12px] font-semibold np-muted">{{ __('Özel anahtar (.key)') }}</label>
                                <textarea id="so-k" wire:model="key" rows="3" class="np-input !h-auto py-2.5 font-mono !text-[11px]" spellcheck="false" autocomplete="off" placeholder="-----BEGIN PRIVATE KEY-----"></textarea>{!! $err('key') !!}</div>
                        @endif
                    </div>
                </form>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="install" wire:loading.attr="disabled" wire:target="install" class="np-btn np-btn-primary">{{ __('Sertifikayı kur') }}</button>
                </div>
            @endif
        </div>
    </div>
@endif
</div>
