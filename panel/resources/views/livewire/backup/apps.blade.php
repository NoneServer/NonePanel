@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $copy = '$copy($el.dataset.v)'; // CSP uyumlu yardımcı (#108)
    $val = fn ($v) => '<button type="button" class="np-badge inline-flex items-center gap-1 font-mono !py-0.5" style="background:var(--surface-2)" data-v="'.e($v).'" x-on:click="'.e($copy).'" title="'.e(__('Kopyala')).'">'.e($v).'</button>';
    $ok = fn ($p) => $cfg['configured'][$p] ?? false;
    $badge = function ($p) use ($ok, $tested) {
        if (($tested[$p] ?? null) && $tested[$p] !== 'ok') return '<span class="np-badge np-badge-accent">'.e(__('Hatalı')).'</span>';
        return $ok($p) ? '<span class="np-badge" style="background:var(--success-soft);color:var(--success)">'.e(__('Hazır')).'</span>' : '<span class="np-badge" style="background:var(--surface-2)">'.e(__('Yapılmadı')).'</span>';
    };
@endphp
<div class="flex flex-col gap-6" x-data>
    <section class="np-rise">
        <a href="{{ route('backup.remote') }}" wire:navigate class="text-[13px] np-muted underline">{{ __('Dış yedekleme') }}</a>
        <h1 class="mt-1 text-[30px] font-bold tracking-[-0.6px]">{{ __('Uygulama kayıtları') }}</h1>
        <p class="mt-1.5 max-w-[800px] text-[15px] np-muted">{{ __('Google Drive ve OneDrive, bir sunucunun kullanıcı adına dosya yazabilmesi için bir "uygulama kaydı" ister. Bunu bir kez sen yaparsın; sonra sen ve müşterilerin, kendi Google ya da Microsoft hesabını bir kodla bağlar. Kayıt ücretsizdir ve yaklaşık 10 dakika sürer.') }}</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    {{-- Google --}}
    <section class="np-card np-rise flex flex-col gap-5 !p-6" x-data="{ open: {{ $ok('gdrive') ? 'false' : 'true' }} }">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-lg font-bold">Google Drive</h2>{!! $badge('gdrive') !!}
            <button type="button" class="ml-auto text-[13px] underline" x-on:click="open = !open" x-text="open ? @js(__('Rehberi gizle')) : @js(__('Rehberi göster'))"></button>
        </div>
        <ol x-show="open" class="flex list-decimal flex-col gap-3 pl-5 text-sm leading-relaxed">
            <li>{!! \App\Support\Locale::html(':link adresini aç. Üstteki proje seçiciden “Yeni proje” → ad :name → “Oluştur”. Sonraki her adımda üstte bu projenin seçili olduğundan emin ol.', ['link' => '<a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener" class="underline">console.cloud.google.com</a>', 'name' => $val('NonePanel')]) !!}</li>
            <li>{!! \App\Support\Locale::html('Google Drive API sayfasını aç (:link) ve “Etkinleştir”e bas.', ['link' => '<a href="https://console.cloud.google.com/apis/library/drive.googleapis.com" target="_blank" rel="noopener" class="underline">Drive API</a>']) !!}</li>
            <li>{!! \App\Support\Locale::html(':link → “Başlayın”. Uygulama adı :name, kullanıcı destek e-postası kendi adresin → İleri. Kitle: “Harici (External)” → İleri. İletişim bilgileri: e-postan → İleri. Koşulları kabul et → “Oluştur”.', ['link' => '<a href="https://console.cloud.google.com/auth/overview" target="_blank" rel="noopener" class="underline">Google Auth Platform</a>', 'name' => $val('NonePanel Yedekleme')]) !!}</li>
            <li>{!! \App\Support\Locale::html('Markalama (Branding): :link sayfasında ad ve destek e-postası görünür; logo, ana sayfa ve gizlilik bağlantısı alanlarını şimdilik boş bırak. Google, uygulama adını ve logoyu izin ekranında ancak marka doğrulamasından sonra gösterir; o zamana kadar izin ekranında ad görünmemesi normaldir, yedekleme yine çalışır. Kendi adın ve logon görünsün istersen aşağıdaki “Marka doğrulaması” bölümüne bak.', ['link' => '<a href="https://console.cloud.google.com/auth/branding" target="_blank" rel="noopener" class="underline">Markalama</a>']) !!}</li>
            <li>{!! \App\Support\Locale::html('Veri erişimi (Data Access): :link → “Kapsam ekle veya kaldır” → listeden :scope seç → “Güncelle” → “Kaydet”. Bu kapsam yalnızca NonePanel\'in kendi oluşturduğu dosyalara izin verir; Google incelemesi gerektirmez.', ['link' => '<a href="https://console.cloud.google.com/auth/scopes" target="_blank" rel="noopener" class="underline">Veri erişimi</a>', 'scope' => $val('.../auth/drive.file')]) !!}</li>
            <li>{!! \App\Support\Locale::html('Kitle (Audience): :link → “Uygulamayı yayınla” → “Onayla”. Durum “Üretimde (In production)” olmalı. Önemli: “Test” durumunda kalırsa bağlantı 7 günde bir kopar.', ['link' => '<a href="https://console.cloud.google.com/auth/audience" target="_blank" rel="noopener" class="underline">Kitle</a>']) !!}</li>
            <li>{!! \App\Support\Locale::html('İstemciler (Clients): :link → “İstemci oluştur”. Uygulama türü: “TV\'ler ve Sınırlı Giriş cihazları”. Ad: :name → “Oluştur”.', ['link' => '<a href="https://console.cloud.google.com/auth/clients" target="_blank" rel="noopener" class="underline">İstemciler</a>', 'name' => $val('NonePanel')]) !!}</li>
            <li>{{ __('Açılan pencerede görünen İstemci kimliği ve İstemci gizli anahtarı değerlerini aşağıya yapıştır ve kaydet. Kaydedince bağlantı otomatik denenir.') }}</li>
        </ol>
        <details x-show="open" class="rounded-xl border p-4 text-sm leading-relaxed" style="border-color:var(--border)">
            <summary class="cursor-pointer font-semibold">{{ __('Marka doğrulaması (isteğe bağlı): izin ekranında kendi adın ve logon görünsün') }}</summary>
            <ol class="mt-3 flex list-decimal flex-col gap-2 pl-5">
                <li>{{ __('Kendi alan adında herkese açık bir ana sayfa ve aynı alan adında bir gizlilik politikası sayfası olsun (ör. siten ve siten/gizlilik). Ana sayfa gizlilik sayfasına bağlantı vermeli.') }}</li>
                <li>{!! \App\Support\Locale::html('Alan adını :link\'da doğrula (yedekleme için kullandığın Google hesabıyla).', ['link' => '<a href="https://search.google.com/search-console" target="_blank" rel="noopener" class="underline">Google Search Console</a>']) !!}</li>
                <li>{{ __('Markalama sayfasında logo yükle; Uygulama ana sayfası ve Gizlilik politikası bağlantılarını yaz; Yetkili alan adlarına alan adını ekle → Kaydet.') }}</li>
                <li>{{ __('Google denetimi tamamlayınca Markalama sayfasında “Markayı yayınla” çıkar; basınca adın ve logon izin ekranında görünür. Sorun bulunursa aynı sayfada “Sorunları göster” ile görürsün. İnceleme birkaç gün sürebilir; bu sürede yedekleme çalışmaya devam eder.') }}</li>
            </ol>
        </details>
        <form wire:submit="save('google')" class="grid gap-4 sm:grid-cols-2">
            <div class="flex flex-col gap-1.5"><label for="g-id" class="text-[12px] font-semibold np-muted">{{ __('İstemci kimliği (Client ID)') }}</label>
                <input id="g-id" wire:model="googleId" class="np-input font-mono text-[13px]" placeholder="123456789-abc….apps.googleusercontent.com" spellcheck="false" autocomplete="off"></div>
            <div class="flex flex-col gap-1.5"><label for="g-sec" class="text-[12px] font-semibold np-muted">{{ __('İstemci gizli anahtarı (Client secret)') }}</label>
                <input id="g-sec" type="password" wire:model="googleSecret" class="np-input font-mono text-[13px]" placeholder="{{ ($cfg['google_secret_set'] ?? false) ? __('kayıtlı — değiştirmek için yaz') : 'GOCSPX-…' }}" autocomplete="off"></div>
            <div class="sm:col-span-2 flex flex-wrap items-center justify-between gap-3">
                <div class="text-[13px]">
                    @if (($tested['gdrive'] ?? null) === 'ok')<span style="color:var(--success)">{{ __('Bağlantı denendi: Google kaydı doğru.') }}</span>
                    @elseif ($tested['gdrive'] ?? null)<span style="color:var(--accent-text)">{{ $tested['gdrive'] }}</span>@endif
                    {!! $err('google') !!}</div>
                <div class="flex gap-2">
                    @if ($ok('gdrive'))<button type="button" wire:click="test('gdrive')" class="np-btn" wire:loading.attr="disabled">{{ __('Dene') }}</button>@endif
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('Kaydet') }}</button>
                </div>
            </div>
        </form>
    </section>

    {{-- Microsoft --}}
    <section class="np-card np-rise flex flex-col gap-5 !p-6" x-data="{ open: {{ $ok('onedrive') ? 'false' : 'true' }} }">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-lg font-bold">OneDrive</h2>{!! $badge('onedrive') !!}
            <button type="button" class="ml-auto text-[13px] underline" x-on:click="open = !open" x-text="open ? @js(__('Rehberi gizle')) : @js(__('Rehberi göster'))"></button>
        </div>
        <ol x-show="open" class="flex list-decimal flex-col gap-3 pl-5 text-sm leading-relaxed">
            <li>{!! \App\Support\Locale::html(':link adresine gir. Kişisel Microsoft hesabıyla giriyorsan ve "dizin yok / kiracı yok" uyarısı çıkarsa önce ücretsiz bir Azure hesabı açman gerekir; açtıktan sonra bu adresten devam et.', ['link' => '<a href="https://entra.microsoft.com/" target="_blank" rel="noopener" class="underline">entra.microsoft.com</a>']) !!}</li>
            <li>{!! \App\Support\Locale::html('“Uygulamalar → Uygulama kayıtları → Yeni kayıt”. Ad: :name. Desteklenen hesap türleri: “Herhangi bir kuruluş dizinindeki hesaplar ve kişisel Microsoft hesapları”. Yönlendirme URI\'si boş kalsın → “Kaydet”.', ['name' => $val('NonePanel Yedekleme')]) !!}</li>
            <li>{!! \App\Support\Locale::html('“Kimlik doğrulama (Authentication)” → Gelişmiş ayarlar → “Ortak istemci akışlarına izin ver (Allow public client flows)”: “Evet” → “Kaydet”. Bu olmadan kodla giriş çalışmaz.') !!}</li>
            <li>{!! \App\Support\Locale::html('“API izinleri → İzin ekle → Microsoft Graph → Temsilci izinleri”: :a, :b ve :c seç → “İzin ekle”. Uygulama klasörü izni NonePanel\'in yalnızca kendi klasörüne (Uygulamalar/NonePanel Yedekleme) erişmesini sağlar.', ['a' => $val('Files.ReadWrite.AppFolder'), 'b' => $val('offline_access'), 'c' => $val('User.Read')]) !!}</li>
            <li>{{ __('Genel bakış sayfasındaki "Uygulama (istemci) kimliği" değerini aşağıya yapıştır ve kaydet. OneDrive için gizli anahtar gerekmez.') }}</li>
        </ol>
        <form wire:submit="save('ms')" class="grid gap-4 sm:grid-cols-2">
            <div class="flex flex-col gap-1.5"><label for="m-id" class="text-[12px] font-semibold np-muted">{{ __('Uygulama (istemci) kimliği') }}</label>
                <input id="m-id" wire:model="msId" class="np-input font-mono text-[13px]" placeholder="00000000-0000-0000-0000-000000000000" spellcheck="false" autocomplete="off"></div>
            <div class="sm:col-span-2 flex flex-wrap items-center justify-between gap-3">
                <div class="text-[13px]">
                    @if (($tested['onedrive'] ?? null) === 'ok')<span style="color:var(--success)">{{ __('Bağlantı denendi: Microsoft kaydı doğru.') }}</span>
                    @elseif ($tested['onedrive'] ?? null)<span style="color:var(--accent-text)">{{ $tested['onedrive'] }}</span>@endif
                    {!! $err('ms') !!}</div>
                <div class="flex gap-2">
                    @if ($ok('onedrive'))<button type="button" wire:click="test('onedrive')" class="np-btn" wire:loading.attr="disabled">{{ __('Dene') }}</button>@endif
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('Kaydet') }}</button>
                </div>
            </div>
        </form>
    </section>

    <section class="np-card !p-5 text-[13px] np-muted">
        {{ __('Güvenlik: bu kimlikler yalnızca "bu sunucu, izin veren kullanıcının adına kendi klasörüne yazabilir" demektir; tek başına hiçbir hesaba erişim vermez. Her kullanıcı kendi hesabıyla ayrıca izin verir ve izni Google ya da Microsoft hesap ayarlarından istediği an geri alabilir. Yedekler ayrıca sunucuda şifrelenir.') }}
    </section>
</div>
