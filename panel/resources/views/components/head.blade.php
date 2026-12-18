<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex, nofollow">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="icon" href="/favicon.ico" sizes="32x32">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<meta name="theme-color" content="#14121F">
<title>{{ isset($title) ? __($title).' · ' : '' }}{{ \App\Support\Brand::name() }}</title>
{{-- Tema yanıp sönmesin diye CSS'ten önce okunur; satır içi betik yok (CSP, karar #108) --}}
<meta name="np-theme-default" content="{{ \App\Support\Brand::theme() }}">
<script src="/np-theme.js"></script>
{{-- JS'teki metinler (toast, hata) için çeviriler --}}
<meta name="np-t" content="{{ json_encode(['serverError' => __('Sunucu bir hata döndürdü (:status). İşlem kaydı audit\'te.'), 'serverBusy' => __('Panel birkaç saniyeliğine yanıt veremedi (servisler yeniden başlıyor olabilir, ör. sistem güncellemesi sırasında). Kendiliğinden düzelir.'), 'emptyResponse' => __('Sunucudan boş yanıt geldi. Sayfayı yenilemeyi dene.'), 'requestFailed' => __('İstek başarısız oldu (:status).'), 'copied' => __('Kopyalandı.'), 'bps' => __('B/sn'), 'kbps' => __('KB/sn'), 'mbps' => __('MB/sn'), 'gbps' => __('GB/sn'), 'day' => __('gün')], JSON_UNESCAPED_UNICODE) }}">
@vite(['resources/css/app.css', 'resources/js/app.js'])
@if ($npAccent = \App\Support\Brand::accentCss())<style>{!! $npAccent !!}</style>@endif
