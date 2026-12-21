@props(['text', 'label' => null])
{{-- "i" bilgi düğmesi: tıklayınca (masaüstünde üzerine gelince de) açıklama baloncuğu (#143) --}}
<span class="np-itip" x-data="npInfoTip" x-on:mouseenter="hover(true)" x-on:mouseleave="hover(false)" x-on:keydown.escape="close()" x-on:click.outside="close()">
    <button type="button" x-on:click.prevent.stop="toggle()" class="np-itip-btn" x-bind:aria-expanded="open" aria-label="{{ $label ? __(':l nedir?', ['l' => $label]) : __('Açıklama') }}">i</button>
    <span x-show="open" x-cloak x-transition.opacity.duration.120ms class="np-itip-pop" role="tooltip">{{ $text }}</span>
</span>
