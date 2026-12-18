{{-- Bu sayfanın kılavuz konusu (#118): rota kılavuzdaki bir konunun "routes" listesindeyse doğrudan o konu --}}
@props(['panel' => 'root', 'big' => true])
@php
    $npDocSlug = \App\Support\Docs::forRoute($panel, request()->route()?->getName());
    $npDocRoute = $panel === 'root' ? 'help' : 'u.help';
@endphp
<a href="{{ $npDocSlug ? route($npDocRoute, ['slug' => $npDocSlug]) : route($npDocRoute) }}" wire:navigate
   class="{{ $big ? 'h-[46px] w-[46px]' : 'h-11 w-11' }} grid flex-none place-items-center rounded-[14px] border text-[17px] font-bold"
   style="background:var(--surface);border-color:var(--border)"
   title="{{ $npDocSlug ? __('Bu sayfanın kullanım kılavuzu') : __('Yardım ve kullanım kılavuzu') }}" aria-label="{{ $npDocSlug ? __('Bu sayfanın kullanım kılavuzu') : __('Yardım ve kullanım kılavuzu') }}">?</a>
