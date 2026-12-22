@php
    $ops = config('audit-ops.ops');
    $res = ['success' => [__('başarılı'), 'np-badge-ok'], 'failure' => [__('başarısız'), 'np-badge-accent'], 'rejected' => [__('reddedildi'), 'np-badge-warn'], 'replay' => [__('tekrar'), 'np-badge-off']];
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Audit kayıtları') }}</h1>
        <p class="mt-1.5 text-[15px] np-muted">{!! \App\Support\Locale::html('Sunucuda değişiklik yapan her işlem ve reddedilen her istek NoneCore tarafından kaydedilir: ne, kim, ne zaman, sonuç. Parolalar ve anahtarlar kayda :mask olarak geçer.', ['mask' => '<span class="font-mono">***</span>']) !!}</p>
    </section>

    <section class="flex flex-wrap gap-3">
        <select wire:model.live="area" class="np-input sm:!w-auto sm:min-w-[200px]" aria-label="{{ __('Alan') }}">
            <option value="">{{ __('Tüm alanlar') }}</option>
            @foreach (config('audit-ops.areas') as $k => $l)<option value="{{ $k }}" @selected($area === $k)>{{ __($l) }}</option>@endforeach
        </select>
        <select wire:model.live="result" class="np-input sm:!w-auto sm:min-w-[170px]" aria-label="{{ __('Sonuç') }}">
            <option value="">{{ __('Tüm sonuçlar') }}</option>
            <option value="success" @selected($result === 'success')>{{ __('Başarılı') }}</option>
            <option value="failure" @selected($result === 'failure')>{{ __('Başarısız') }}</option>
            <option value="rejected" @selected($result === 'rejected')>{{ __('Reddedildi') }}</option>
        </select>
        <div class="relative min-w-[200px] flex-1">
            <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="17" /></span>
            <input wire:model.live.debounce.400ms="q" value="{{ $q }}" class="np-input !pl-11" placeholder="{{ __('Hesap, alan adı, kullanıcı, işlem…') }}" aria-label="{{ __('Ara') }}">
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="np-card !p-0 overflow-hidden">
        @forelse ($entries as $e)
            @php $r = $res[$e['result']] ?? [$e['result'], 'np-badge-off']; $id = $e['request_id'] ?? md5(json_encode($e)); @endphp
            <div wire:key="a-{{ $id }}" class="border-b last:border-0" style="border-color:var(--border)">
                <button type="button" wire:click="toggle('{{ $id }}')" class="grid w-full items-center gap-x-3 gap-y-1 px-5 py-3 text-left md:grid-cols-[150px_minmax(0,1fr)_auto]" aria-expanded="{{ $open === $id ? 'true' : 'false' }}">
                    <span class="font-mono text-[12px] np-muted" title="{{ $e['at'] }}">{{ \Carbon\Carbon::parse($e['at'])->timezone(config('app.timezone'))->format('d.m.Y H:i:s') }}</span>
                    <span class="min-w-0">
                        <span class="font-semibold">{{ __($ops[$e['op']] ?? $e['op']) }}</span>
                        @if ($s = \App\Livewire\Audit::summary($e))<span class="text-[13px] np-muted"> · {{ $s }}</span>@endif
                        <span class="block truncate text-[12px] np-muted">{{ ($e['actor'] ?? '') === 'zamanlayıcı' ? __('zamanlayıcı') : (($e['actor'] ?? '') !== '' ? preg_replace('/(^|→ )(customer|müşteri):/u', '$1'.__('müşteri').':', $e['actor']) : ($e['transport'] === 'socket' ? __('sunucudan (root komut satırı)') : $e['peer'])) }}</span>
                    </span>
                    <span class="flex items-center gap-2"><span class="np-badge {{ $r[1] }}">{{ $r[0] }}</span>@if (! empty($e['error_code']))<span class="font-mono text-[11px] np-muted">{{ $e['error_code'] }}</span>@endif</span>
                </button>
                @if ($open === $id)
                    <div class="px-5 pb-4">
                        <pre class="overflow-x-auto rounded-lg px-3 py-2 font-mono text-[12px]" style="background:var(--surface-2)">{{ json_encode(['op' => $e['op'], 'params' => $e['params'] ?? null, 'transport' => $e['transport'], 'peer' => $e['peer'], 'actor' => $e['actor'] ?? null, 'duration_ms' => $e['duration_ms'] ?? null, 'request_id' => $e['request_id'] ?? null], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                    </div>
                @endif
            </div>
        @empty
            <div class="px-5 py-12 text-center text-sm np-muted">{{ $area || $result || $q ? __('Filtreyle eşleşen kayıt yok.') : __('Henüz kayıt yok.') }}</div>
        @endforelse
    </section>
    @if ($next > 0)
        <div class="flex justify-center"><button type="button" wire:click="more" class="np-btn" wire:loading.attr="disabled" wire:target="more">{{ __('Daha eski kayıtlar') }}</button></div>
    @endif
</div>
