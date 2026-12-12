@props(['size' => 36, 'invert' => false])
@if ($npLogo = \App\Support\Brand::logoUrl())
<img src="{{ $npLogo }}" width="{{ $size }}" height="{{ $size }}" alt="" class="shrink-0 rounded-xl object-contain" style="width:{{ $size }}px;height:{{ $size }}px">
@else
<svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 64 64" aria-hidden="true" class="shrink-0"><rect width="64" height="64" rx="16" fill="{{ $invert ? '#FFFFFF' : '#14121F' }}"/><circle cx="32" cy="32" r="17" fill="none" style="stroke:var(--signal,#F0353D)" stroke-width="7"/><rect x="25" y="27" width="14" height="3.5" rx="1.75" fill="{{ $invert ? '#14121F' : '#FFFFFF' }}"/><rect x="25" y="34" width="9" height="3.5" rx="1.75" fill="{{ $invert ? '#14121F' : '#FFFFFF' }}" opacity=".6"/></svg>
@endif
