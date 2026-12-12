@props(['size' => 19])
{{-- Panel adı: Görünüm'de ad verilmişse o, yoksa NonePanel kelime işareti (karar #101) --}}
@if (\App\Support\Brand::custom())
<span {{ $attributes->merge(['class' => 'line-clamp-2 font-bold leading-tight']) }} style="font-size:{{ min($size, 17) }}px">{{ \App\Support\Brand::name() }}</span>
@else
<span {{ $attributes->merge(['class' => 'block font-light']) }} style="font-size:{{ $size }}px">n<span class="font-bold" style="color:var(--signal)">O</span>ne<span class="font-semibold">panel</span></span>
@endif
