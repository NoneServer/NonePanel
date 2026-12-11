<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex, nofollow">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="icon" href="/favicon.ico" sizes="32x32">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<meta name="theme-color" content="#14121F">
<title>{{ isset($title) ? __($title).' · ' : '' }}NonePanel</title>
{{-- Tema yanıp sönmesin diye CSS'ten önce okunur --}}
<script>try{document.documentElement.dataset.theme=localStorage.getItem('np-theme')||'dark'}catch(e){document.documentElement.dataset.theme='dark'}</script>
{{-- JS'teki metinler (toast, hata) için çeviriler --}}
<script>window.npT=@js(['serverError' => __('Sunucu bir hata döndürdü (:status). İşlem kaydı audit\'te.'), 'emptyResponse' => __('Sunucudan boş yanıt geldi. Sayfayı yenilemeyi dene.'), 'requestFailed' => __('İstek başarısız oldu (:status).')]);</script>
@vite(['resources/css/app.css', 'resources/js/app.js'])
