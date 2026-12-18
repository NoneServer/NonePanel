@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $ds2 = fn ($list) => collect($list)->filter(fn ($d) => preg_match('/^\d+ \d+ 2 /', $d))->values()->all() ?: $list;
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">DNSSEC</h1>
        <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('DNSSEC, alan adının DNS yanıtlarını imzalar; araya giren biri sahte bir IP döndüremez. Açtıktan sonra çıkan DS kaydını alan adını aldığın firmanın panelinde DNSSEC bölümüne girmen gerekir; girilmezse imza kullanılmaz ama zarar da vermez.') }}</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <div class="relative max-w-[420px]">
        <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="17" /></span>
        <input wire:model.live.debounce.250ms="q" value="{{ $q }}" class="np-input !pl-11" placeholder="{{ __('Alan adı ara') }}" aria-label="{{ __('Ara') }}">
    </div>

    <section class="flex flex-col gap-2.5">
        @forelse ($rows as $z)
            <article wire:key="ds-{{ $z['name'] }}" class="np-card np-rise flex flex-wrap items-center gap-4 !px-5 !py-4">
                <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:{{ $z['dnssec'] ? 'var(--success-soft)' : 'var(--surface-2)' }};color:{{ $z['dnssec'] ? 'var(--success)' : 'inherit' }}"><x-icon name="shield" :size="18" /></span>
                <div class="min-w-0 flex-1">
                    <div class="font-bold">{{ $z['name'] }}</div>
                    <div class="text-[13px] np-muted">{{ $z['dnssec'] ? __('İmzalı') : __('İmzasız') }}</div>
                </div>
                @if ($z['dnssec'])
                    <button type="button" wire:click="open('ds', '{{ $z['name'] }}')" class="np-btn !py-2 text-[13px]">{{ __('DS kaydı') }}</button>
                    <button type="button" wire:click="open('disable', '{{ $z['name'] }}')" class="np-btn !py-2 text-[13px]">{{ \App\Support\Locale::c('Kapat', 'dnssec') }}</button>
                @else
                    <button type="button" wire:click="open('enable', '{{ $z['name'] }}')" class="np-btn np-btn-primary !py-2 text-[13px]">{{ __('Aç') }}</button>
                @endif
            </article>
        @empty
            <div class="np-card py-12 text-center text-sm np-muted">{{ $q !== '' ? __('Eşleşen bölge yok') : __('Henüz DNS bölgesi yok') }}</div>
        @endforelse
    </section>

    @if ($modal)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[10vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="dsm-{{ $modal }}">
            <div role="dialog" aria-modal="true" aria-labelledby="dsm-title" class="np-rise w-full max-w-[600px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                @if ($modal === 'enable')
                    <h2 id="dsm-title" class="text-xl font-bold">{{ __(':z için DNSSEC açılsın mı?', ['z' => $target]) }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Bölge ECDSA P-256 anahtarıyla imzalanır. Sonraki adımda alan adı firmasına girilecek DS kaydı gösterilir.') }}</p>
                    {!! $err('ack') !!}
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="button" wire:click="apply" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Aç') }}</button></div>
                @elseif ($modal === 'disable')
                    <h2 id="dsm-title" class="text-xl font-bold">{{ __(':z için DNSSEC kapatılsın mı?', ['z' => $target]) }}</h2>
                    <p class="mt-2 rounded-xl px-3.5 py-2.5 text-[13px]" style="background:var(--accent-soft)">{{ __('Önce alan adı firmasındaki DS kaydını sil ve en az 1–2 gün bekle. DS kaydı dururken imza kaldırılırsa DNSSEC denetleyen çözücüler (ör. Google, Cloudflare) alan adını bulamaz: site ve e-posta bu kullanıcılar için kesilir.') }}</p>
                    <label class="mt-4 flex cursor-pointer items-start gap-2.5 text-sm"><input type="checkbox" wire:model="ack" class="mt-1"><span class="font-semibold">{{ __('DS kaydını alan adı firmasından kaldırdım (ya da hiç eklemedim)') }}</span></label>
                    {!! $err('ack') !!}
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="button" wire:click="apply" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ \App\Support\Locale::c('Kapat', 'dnssec') }}</button></div>
                @elseif ($modal === 'ds' && $info)
                    <h2 id="dsm-title" class="text-xl font-bold">{{ __(':z — DS kaydı', ['z' => $target]) }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Alan adı firmasının panelinde DNSSEC / DS kaydı bölümüne aşağıdaki değerleri gir. Çoğu firma ayrı alanlar ister: Anahtar etiketi, Algoritma, Özet türü, Özet.') }}</p>
                    @foreach ($ds2($info['ds']) as $d)
                        @php [$tag, $alg, $dt, $dig] = array_pad(explode(' ', $d, 4), 4, ''); @endphp
                        <div class="mt-4 grid gap-2 rounded-xl px-4 py-3 text-[13px]" style="background:var(--surface-2)">
                            <div class="grid grid-cols-[150px_minmax(0,1fr)] gap-2"><span class="np-muted">{{ __('Anahtar etiketi') }}</span><span class="font-mono">{{ $tag }}</span></div>
                            <div class="grid grid-cols-[150px_minmax(0,1fr)] gap-2"><span class="np-muted">{{ __('Algoritma') }}</span><span class="font-mono">{{ $alg }} ({{ $info['algorithm'] }})</span></div>
                            <div class="grid grid-cols-[150px_minmax(0,1fr)] gap-2"><span class="np-muted">{{ __('Özet türü') }}</span><span class="font-mono">{{ $dt }} ({{ $dt === '2' ? 'SHA-256' : ($dt === '4' ? 'SHA-384' : $dt) }})</span></div>
                            <div class="grid grid-cols-[150px_minmax(0,1fr)] gap-2"><span class="np-muted">{{ __('Özet') }}</span><span class="break-all font-mono">{{ $dig }}</span></div>
                        </div>
                        <x-copy-field label="DS" :value="$d" class="mt-2" />
                    @endforeach
                    <div class="mt-6 flex justify-end"><button type="button" wire:click="close" class="np-btn np-btn-primary">{{ __('Tamam') }}</button></div>
                @endif
            </div>
        </div>
    @endif
</div>
