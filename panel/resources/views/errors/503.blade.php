@extends('errors::layout')
@section('code', 'HTTP 503')
@section('title', __('Panel kısa bir süreliğine bakımda'))
@section('body')
<p>{{ __('Panel güncelleniyor ya da yeniden başlatılıyor. Sunucudaki siteler bundan etkilenmez. Birkaç saniye sonra sayfayı yenile.') }}</p>
@endsection
