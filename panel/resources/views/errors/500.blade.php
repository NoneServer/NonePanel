@extends('errors::layout')
@section('code', 'HTTP 500')
@section('title', __('Beklenmeyen bir hata oluştu'))
@section('body')
<p>{{ __('İşlem sırasında panelde bir hata oluştu ve kaydedildi. Sayfayı yenileyip yeniden dene.') }}</p>
<p>{{ __('Sürerse sunucu yöneticisi ayrıntıyı panel günlüğünde görebilir:') }} <code>/opt/nonepanel/panel/storage/logs</code></p>
@endsection
