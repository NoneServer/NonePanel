@php
    $S = \App\Livewire\Accounts\Features::STATUS;
    $groups = collect($defs)->groupBy(fn ($d) => $d[5], preserveKeys: true);
    $fmt = fn ($d, $v) => match ($d[2]) { 'bool' => $v ? __('Açık') : __('Kapalı'), 'int' => $v === -1 ? __('Sınırsız') : (string) $v, 'php' => $v ? implode(', ', $v) : __('Tüm kurulu sürümler') };
    $switch = fn ($on) => 'background:'.($on ? 'var(--success)' : 'var(--track)');
@endphp
<div class="flex flex-col gap-5">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Hesap özellikleri') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Paket her özelliğin varsayılanını belirler; tek bir hesap için farklı ayarlanabilir. Kaydedince değişiklik ilgili hesaplara hemen uygulanır.') }}</p>
        </div>
        <div class="flex gap-1.5 rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)" role="tablist">
            @foreach (['packages' => __('Paketler'), 'account' => __('Hesap bazında')] as $k => $l)
                <button type="button" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $k }}')" class="rounded-[10px] px-3.5 py-2 text-sm font-semibold" style="{{ $tab === $k ? 'background:var(--surface-2);color:var(--text)' : 'color:var(--text-muted)' }}">{{ __($l) }}</button>
            @endforeach
        </div>
    </section>

    @if ($tab === 'packages')
        <form wire:submit="savePackages" class="flex flex-col gap-4">
            <section class="np-card !p-0 overflow-x-auto">
                <table class="w-full min-w-[640px] border-collapse text-sm">
                    <thead><tr class="text-left">
                        <th class="px-5 py-3.5 font-semibold np-muted">{{ __('Özellik') }}</th>
                        @foreach ($packages as $p)<th class="px-4 py-3.5 text-center font-bold">{{ $p->label() }}
                            <button type="button" wire:click="packageAllOpen({{ $p->id }})" class="mt-1 block w-full text-[11px] font-semibold hover:underline" style="color:var(--accent-text)">{{ __('Tümünü aç / sınırsız') }}</button></th>@endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($groups as $group => $items)
                            <tr><td colspan="{{ $packages->count() + 1 }}" class="px-5 pb-1.5 pt-4 text-[12px] font-bold uppercase tracking-wider np-muted">{{ __($group) }}</td></tr>
                            @foreach ($items as $k => $d)
                                <tr class="border-t" style="border-color:var(--border)" wire:key="pk-{{ $k }}">
                                    <td class="px-5 py-3">
                                        <div class="font-semibold">{{ __($d[0]) }}</div>
                                        @if ($d[1])<div class="mt-0.5 max-w-[420px] text-[12px] np-muted">{{ __($d[1]) }}</div>@endif
                                        @if ($d[4] !== 'now')<span class="np-badge {{ $S[$d[4]][1] }} mt-1.5">{{ __($S[$d[4]][0]) }}</span>@endif
                                    </td>
                                    @foreach ($packages as $p)
                                        <td class="px-4 py-3 text-center">
                                            @if ($d[2] === 'bool')
                                                @php $on = (bool) ($matrix[$p->id][$k] ?? false); @endphp
                                                <button type="button" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-label="{{ $p->label() }}: {{ __($d[0]) }}" wire:click="$set('matrix.{{ $p->id }}.{{ $k }}', {{ $on ? 'false' : 'true' }})"
                                                    class="relative inline-block h-6 w-10 rounded-full transition-colors" style="{{ $switch($on) }}"><span class="absolute top-[3px] h-[18px] w-[18px] rounded-full bg-white transition-all" style="left:{{ $on ? '19px' : '3px' }}"></span></button>
                                            @elseif ($d[2] === 'int')
                                                <input type="number" min="-1" max="100000" wire:model="matrix.{{ $p->id }}.{{ $k }}" value="{{ $matrix[$p->id][$k] ?? 0 }}" class="np-input !h-10 w-24 text-center font-mono" aria-label="{{ $p->label() }}: {{ __($d[0]) }}">
                                            @else
                                                <a href="{{ route('accounts.packages') }}" wire:navigate class="font-mono text-[13px] underline" title="{{ __('Paket düzenleme penceresinden değiştirilir') }}">{{ $fmt($d, $p->php_versions) }}</a>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </section>
            <p class="text-[12px] np-muted">{{ __('Sınırlarda -1 sınırsız, 0 yok demektir. Kaydedince uygulanan özellik değişen paketlerdeki hesaplara hemen aktarılır; hesap bazında farklı ayarlanmış olanlar etkilenmez.') }}</p>
            <div class="np-savebar sticky bottom-24 z-10 flex justify-end lg:bottom-4"><button type="submit" class="np-btn np-btn-primary h-[50px] px-6 text-base" style="box-shadow:var(--shadow-float)">{{ __('Kaydet') }}</button></div>
        </form>
    @else
        <section class="flex flex-wrap items-center gap-3">
            <select wire:model.live="account" class="np-input max-w-[420px]" aria-label="{{ __('Hesap seç') }}">
                <option value="">{{ __('Hesap seç…') }}</option>
                @foreach ($accounts as $a)<option value="{{ $a->username }}" @selected($account === $a->username)>{{ $a->domain }} ({{ $a->username }})</option>@endforeach
            </select>
            @if ($acc)<span class="text-sm np-muted">{{ __('Paket:') }} <strong style="color:var(--text)">{{ $acc->package?->label() ?? __('Paketsiz') }}</strong></span>@endif
        </section>

        @if ($acc)
            <form wire:submit="saveAccount" class="flex flex-col gap-4">
                @foreach ($groups as $group => $items)
                    <section class="np-card !p-0 overflow-hidden">
                        <h2 class="px-5 pb-1 pt-4 text-[12px] font-bold uppercase tracking-wider np-muted">{{ __($group) }}</h2>
                        @foreach ($items as $k => $d)
                            @php $o = $over[$k] ?? ['mode' => 'package', 'value' => null]; $pv = \App\Services\Features::packageValue($acc->package, $k); @endphp
                            <div class="grid items-center gap-3 border-t px-5 py-3.5 md:grid-cols-[minmax(0,1fr)_auto]" style="border-color:var(--border)" wire:key="ao-{{ $k }}">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2"><span class="font-semibold">{{ __($d[0]) }}</span>@if ($d[4] !== 'now')<span class="np-badge {{ $S[$d[4]][1] }}">{{ __($S[$d[4]][0]) }}</span>@endif</div>
                                    <div class="mt-0.5 text-[12px] np-muted">{{ __('Paketten') }}: {{ $fmt($d, $pv) }}</div>
                                    @error("over.{$k}")<p class="mt-1 text-[13px] font-semibold" style="color:var(--accent-text)">{{ $message }}</p>@enderror
                                </div>
                                <div class="flex flex-wrap items-center gap-2 md:justify-end">
                                    <div class="flex gap-1 rounded-xl border p-1" style="border-color:var(--border);background:var(--surface-2)">
                                        @if ($d[2] === 'bool')
                                            @foreach (['package' => __('Paketten'), 'on' => __('Açık'), 'off' => __('Kapalı')] as $m => $l)
                                                @php $sel = $m === 'package' ? $o['mode'] === 'package' : ($o['mode'] === 'set' && (bool) $o['value'] === ($m === 'on')); @endphp
                                                <button type="button" wire:click="$set('over.{{ $k }}', {{ json_encode($m === 'package' ? ['mode' => 'package', 'value' => $pv] : ['mode' => 'set', 'value' => $m === 'on']) }})"
                                                    class="rounded-lg px-3 py-1.5 text-[13px] font-semibold" style="{{ $sel ? 'background:var(--surface);color:var(--text);box-shadow:var(--shadow-float)' : 'color:var(--text-muted)' }}" aria-pressed="{{ $sel ? 'true' : 'false' }}">{{ __($l) }}</button>
                                            @endforeach
                                        @else
                                            @foreach (['package' => __('Paketten'), 'set' => __('Bu hesaba özel')] as $m => $l)
                                                <button type="button" wire:click="$set('over.{{ $k }}.mode', '{{ $m }}')" class="rounded-lg px-3 py-1.5 text-[13px] font-semibold" style="{{ $o['mode'] === $m ? 'background:var(--surface);color:var(--text);box-shadow:var(--shadow-float)' : 'color:var(--text-muted)' }}" aria-pressed="{{ $o['mode'] === $m ? 'true' : 'false' }}">{{ __($l) }}</button>
                                            @endforeach
                                        @endif
                                    </div>
                                    @if ($o['mode'] === 'set' && $d[2] === 'int')
                                        <input type="number" min="-1" max="100000" wire:model="over.{{ $k }}.value" value="{{ $o['value'] }}" class="np-input !h-10 w-24 text-center font-mono" aria-label="{{ __($d[0]) }}">
                                    @elseif ($o['mode'] === 'set' && $d[2] === 'php')
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach ($phpInstalled as $v)
                                                <label class="flex cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 py-1.5 font-mono text-[13px]" style="border-color:var(--border)"><input type="checkbox" wire:model="over.{{ $k }}.value" value="{{ $v }}" class="h-4 w-4" style="accent-color:var(--accent)" @checked(in_array($v, (array) $o['value'], true))>{{ $v }}</label>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </section>
                @endforeach
                <div class="np-savebar sticky bottom-24 z-10 flex justify-end lg:bottom-4"><button type="submit" class="np-btn np-btn-primary h-[50px] px-6 text-base" style="box-shadow:var(--shadow-float)">{{ __('Kaydet ve uygula') }}</button></div>
            </form>
        @else
            <div class="np-card py-10 text-center text-sm np-muted">{{ __('Özelliklerini değiştirmek istediğin hesabı seç.') }}</div>
        @endif
    @endif
</div>
