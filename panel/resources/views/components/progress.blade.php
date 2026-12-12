{{-- İlerleme çubuğu: value + max verilirse yüzde, verilmezse belirsiz (iş sürüyor ama ne kadar kaldığı bilinmiyor).
     label: üstteki metin; detail: alttaki küçük metin (son günlük satırı vb.); since: başlangıç zamanı (geçen süre) --}}
@props(['value' => null, 'max' => 100, 'label' => null, 'detail' => null, 'since' => null])
@php
    $pct = $value !== null && $max > 0 ? max(0, min(100, round($value / $max * 100))) : null;
    $elapsed = null;
    if ($since) {
        $sec = max(0, now()->diffInSeconds(\Illuminate\Support\Carbon::parse($since), true));
        $elapsed = $sec >= 60 ? intdiv((int) $sec, 60).' '.__('dk').' '.((int) $sec % 60).' '.__('sn') : (int) $sec.' '.__('sn');
    }
@endphp
<div {{ $attributes->merge(['class' => 'flex flex-col gap-1.5']) }}>
    @if ($label || $pct !== null || $elapsed)
        <div class="flex items-center gap-3 text-[13px]">
            @if ($label)<span class="min-w-0 flex-1 truncate font-semibold">{{ $label }}</span>@else<span class="flex-1"></span>@endif
            @if ($elapsed)<span class="np-muted">{{ $elapsed }}</span>@endif
            @if ($pct !== null)<span class="font-mono font-semibold">%{{ $pct }}</span>@endif
        </div>
    @endif
    <div class="np-progress {{ $pct === null ? 'is-indet' : '' }}" role="progressbar" aria-label="{{ $label ?? __('İşlem sürüyor') }}" @if ($pct !== null) aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}" @endif>
        <span style="width:{{ $pct ?? 0 }}%"></span>
    </div>
    @if ($detail)<div class="truncate font-mono text-[12px] np-muted" title="{{ $detail }}">{{ $detail }}</div>@endif
</div>
