@extends('errors::layout')
@section('code', 'HTTP 429')
@section('title', __('Çok fazla istek'))
@section('body')
<p>{{ __('Kısa sürede çok fazla istek gönderildi. Güvenlik için biraz beklemen gerekiyor; bir dakika sonra yeniden dene.') }}</p>
@endsection
