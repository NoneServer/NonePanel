@php $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px]" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : ''; @endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('IP engelleme ve hata sayfaları') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Sitene belirli adreslerden erişimi kapat ve sunucunun hata sayfaları yerine kendi sayfalarını göster.') }}</p>
        </div>
        <div class="flex items-center gap-2"><label for="st-h" class="text-[13px] np-muted">{{ __('Site') }}</label>
            <select id="st-h" wire:model.live="host" class="np-input !h-9 !w-auto font-mono text-[13px]">@foreach ($hosts as $h)<option value="{{ $h }}">{{ $h }}</option>@endforeach</select></div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <form wire:submit="saveIps" class="np-card flex flex-col gap-3">
        <h2 class="text-[15px] font-bold">{{ __('IP engelleme') }}</h2>
        <p class="text-[13px] np-muted">{{ __('Bu adreslerden gelen ziyaretçiler siteyi açamaz (403). Tek adres (203.0.113.7) ya da ağ (203.0.113.0/24), her satıra bir tane; en fazla 200. Saldırı yapan adresleri Ziyaretçi istatistiklerinde ya da site günlüklerinde görebilirsin.') }}</p>
        <label for="st-ips" class="sr-only">{{ __('Engellenecek adresler') }}</label>
        <textarea id="st-ips" wire:model="ips" rows="5" class="np-input !h-auto py-2.5 font-mono text-[13px]" placeholder="203.0.113.7&#10;198.51.100.0/24&#10;2001:db8::/32"></textarea>
        {!! $err('ips') !!}
        <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="saveIps">{{ __('Kaydet') }}</button></div>
    </form>

    <form wire:submit="savePages" class="np-card flex flex-col gap-3">
        <h2 class="text-[15px] font-bold">{{ __('Hata sayfaları') }}</h2>
        <p class="text-[13px] np-muted">{{ __('Sitendeki bir .html dosyasının yolunu yaz (ör. /hata/404.html); dosyayı Dosya yöneticisiyle sitenin klasörüne yükle. Boş bırakılanlarda sunucunun sayfası gösterilir. Not: WordPress gibi uygulamalar kendi 404 sayfalarını kendileri gösterir; buradaki sayfalar web sunucusunun ürettiği hatalar içindir (bulunamayan dosya, erişim engeli, uygulama yanıt vermediğinde).') }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach (['403' => __('403 — erişim yok'), '404' => __('404 — bulunamadı'), '500' => __('500 — sunucu hatası'), '502' => __('502 — uygulama yanıt vermiyor'), '503' => __('503 — geçici olarak kullanılamıyor')] as $c => $l)
                <div class="flex flex-col gap-1.5"><label for="st-p{{ $c }}" class="text-[13px] font-semibold">{{ $l }}</label>
                    <input id="st-p{{ $c }}" wire:model="pages.{{ $c }}" class="np-input font-mono text-[13px]" placeholder="/hata/{{ $c }}.html" spellcheck="false"></div>
            @endforeach
        </div>
        {!! $err('pages') !!}
        <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="savePages">{{ __('Kaydet') }}</button></div>
    </form>
</div>
