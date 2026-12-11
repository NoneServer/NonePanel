@php
    $i = $info;
    $access = [1 => 'PHP_INI_USER', 2 => 'PHP_INI_PERDIR', 4 => 'PHP_INI_SYSTEM', 6 => 'PERDIR|SYSTEM', 7 => 'PHP_INI_ALL'];
    $val = fn ($v) => $v === null || $v === '' ? __('(boş)') : (string) $v;
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('PHP bilgisi') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Kurulu bir PHP sürümünün yapılandırması (phpinfo): php.ini değerleri, yüklü eklentiler ve o sürümü kullanan hesapların havuz ayarları. Bilgiler sunucu tarafında okunur; hiçbir sitede phpinfo sayfası açılmaz.') }}</p>
        </div>
    </section>

    @if ($versions)
        <div class="flex flex-wrap gap-1.5 self-start rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)" role="tablist" aria-label="{{ __('PHP sürümü') }}">
            @foreach ($versions as $v)
                <button type="button" role="tab" wire:click="$set('version', '{{ $v }}')" aria-selected="{{ $version === $v ? 'true' : 'false' }}" class="rounded-[10px] px-4 py-2 text-sm font-semibold" style="{{ $version === $v ? 'background:var(--surface-2)' : '' }}">PHP {{ $v }}</button>
            @endforeach
        </div>
    @endif

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if ($i)
        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" wire:loading.class="opacity-60" wire:target="version">
            <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Sürüm') }}</div><div class="mt-1 font-mono text-lg font-bold">{{ $i['version'] }}</div><div class="text-[12px] np-muted">Zend {{ $i['zend'] }} · {{ $i['arch'] }}</div></div>
            <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Eklenti') }}</div><div class="mt-1 text-lg font-bold">{{ count($i['extensions']) }}</div><div class="text-[12px] np-muted">OPcache: {{ $i['opcache'] === null ? __('yok') : ($i['opcache'] ? __('açık') : __('kapalı')) }}</div></div>
            <div class="np-card !p-5 lg:col-span-2"><div class="text-[13px] np-muted">php.ini</div><div class="mt-1 break-all font-mono text-[13px] font-semibold">{{ $i['ini_file'] ?: __('(yok)') }}</div><div class="text-[12px] np-muted">{{ __(':n ek dosya (conf.d)', ['n' => count($i['scanned'])]) }} · <a href="{{ route('php.ini') }}" wire:navigate class="underline">{{ __('php.ini ayarları') }}</a></div></div>
        </section>

        <section class="np-card !p-0">
            <div class="border-b px-5 py-3 text-[15px] font-bold" style="border-color:var(--border)">{{ __('Önemli ayarlar') }}</div>
            <div class="grid sm:grid-cols-2">
                @foreach (\App\Livewire\Php\Info::KEY as $k)
                    @isset($i['ini'][$k])
                        <div class="flex items-center justify-between gap-3 border-b px-5 py-2.5 text-[13px]" style="border-color:var(--border)"><span class="font-mono np-muted">{{ $k }}</span><span class="font-mono font-semibold">{{ $val($i['ini'][$k]['local']) }}</span></div>
                    @endisset
                @endforeach
            </div>
        </section>

        @if ($i['accounts'])
            <section class="np-card !p-0">
                <div class="border-b px-5 py-3" style="border-color:var(--border)"><div class="text-[15px] font-bold">{{ __('Bu sürümü kullanan hesaplar') }}</div>
                    <div class="text-[12px] np-muted">{{ __('Hesap havuzunda zorlanan değerler (php_admin_value); sitede bunlar php.ini\'nin önüne geçer.') }}</div></div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] border-collapse text-[13px]">
                        <tbody>
                            @foreach ($i['accounts'] as $a)
                                <tr style="border-bottom:1px solid var(--border)">
                                    <td class="w-[220px] px-5 py-3 align-top"><div class="font-semibold">{{ $a['domain'] }}</div><div class="np-muted">{{ $a['account'] }}</div></td>
                                    <td class="px-3 py-3 align-top"><div class="flex flex-wrap gap-1.5">@foreach ($a['values'] as $k => $v)<span class="np-badge font-mono" style="background:var(--surface-2)" title="{{ $k }} = {{ $v }}">{{ $k }} = {{ \Illuminate\Support\Str::limit($v, 48) }}</span>@endforeach</div></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <div class="flex flex-wrap items-center gap-4">
            <div class="relative w-full max-w-[420px]">
                <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="17" /></span>
                <input wire:model.live.debounce.250ms="q" value="{{ $q }}" class="np-input !pl-11" placeholder="{{ __('Ayar ya da eklenti ara') }}" aria-label="{{ __('Ara') }}">
            </div>
            <label class="flex cursor-pointer items-center gap-2 text-[13px]"><input type="checkbox" wire:model.live="onlyChanged">{{ __('Yalnızca varsayılandan farklı olanlar') }}</label>
        </div>

        <section class="np-card !p-0">
            <div class="border-b px-5 py-3 text-[15px] font-bold" style="border-color:var(--border)">{{ __('Eklentiler') }} <span class="font-normal np-muted">({{ count($exts) }})</span></div>
            <div class="flex flex-wrap gap-1.5 px-5 py-4">
                @forelse ($exts as $e)<span class="np-badge font-mono" style="background:var(--surface-2)">{{ $e }}</span>@empty<span class="text-sm np-muted">{{ __('Eşleşen eklenti yok') }}</span>@endforelse
            </div>
        </section>

        <section class="np-card overflow-x-auto !p-0">
            <table class="w-full min-w-[720px] border-collapse text-[13px]">
                <thead><tr class="text-left text-[12px] uppercase tracking-wide np-muted" style="border-bottom:1px solid var(--border)">
                    <th class="px-5 py-3 font-semibold">{{ __('Ayar') }} <span class="normal-case">({{ count($ini) }})</span></th><th class="px-3 py-3 font-semibold">{{ __('Geçerli değer') }}</th><th class="px-3 py-3 font-semibold">{{ __('Ana değer') }}</th><th class="px-5 py-3 font-semibold">{{ __('Değiştirilebilir') }}</th>
                </tr></thead>
                <tbody>
                    @forelse ($ini as $k => $v)
                        <tr wire:key="ini-{{ $k }}" style="border-bottom:1px solid var(--border)">
                            <td class="px-5 py-2 font-mono">{{ $k }}</td>
                            <td class="break-all px-3 py-2 font-mono {{ $v['local'] !== $v['global'] ? 'font-semibold' : '' }}">{{ $val($v['local']) }}</td>
                            <td class="break-all px-3 py-2 font-mono np-muted">{{ $val($v['global']) }}</td>
                            <td class="px-5 py-2 text-[12px] np-muted">{{ $access[$v['access']] ?? $v['access'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-10 text-center np-muted">{{ __('Eşleşen ayar yok') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    @endif
</div>
