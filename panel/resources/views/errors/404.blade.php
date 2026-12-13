@extends('errors::layout')
@section('code', 'HTTP 404')
@section('title', __('Sayfa bulunamadı'))
@section('body')
<p>{{ __('Bu adreste bir sayfa yok. Bağlantı eski olabilir ya da kayıt silinmiş olabilir. Menüden ya da Ctrl+K araması ile aradığın sayfaya ulaşabilirsin.') }}</p>
@endsection
