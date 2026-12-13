@extends('errors::layout')
@section('code', 'HTTP 419')
@section('title', __('Oturum süren doldu'))
@section('body')
<p>{{ __('Sayfa uzun süre açık kaldığı için güvenlik anahtarının süresi doldu. Sayfayı yenileyip işlemi yeniden yap; gerekirse tekrar giriş yap.') }}</p>
@endsection
@section('actions')
<a class="btn primary" href="{{ url()->previous() }}">{{ __('Sayfayı yenile') }}</a>
<a class="btn" href="/">{{ __('Ana sayfaya dön') }}</a>
@endsection
