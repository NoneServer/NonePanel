@extends('errors::layout')
@section('code', 'HTTP 403')
@section('title', __('Bu sayfaya erişim iznin yok'))
@section('body')
<p>{{ $exception?->getMessage() && ! str_starts_with($exception->getMessage(), 'This action') ? $exception->getMessage() : __('Hesabının bu sayfayı ya da işlemi kullanma yetkisi yok. Bir hata olduğunu düşünüyorsan sunucu yöneticisine haber ver.') }}</p>
@endsection
