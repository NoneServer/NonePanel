@php $max = (int) ($lim['box_mb'] ?? -1); @endphp
<div class="flex flex-col gap-1.5">
    <label for="mm-q" class="text-[13px] font-semibold">{{ __('Kota (MB)') }}</label>
    <input id="mm-q" type="number" min="{{ $max < 0 ? 0 : 1 }}" @if ($max >= 0) max="{{ $max }}" @endif wire:model="mQuota" class="np-input max-w-[200px] font-mono">
    <p class="text-[12px] np-muted">{{ $max < 0 ? __('0 kotasız demektir. E-posta hesabı yine hesabın disk kotası içinde kalır.') : __('Bu pakette e-posta hesabı başına en çok :m MB.', ['m' => $max]) }}</p>
</div>
