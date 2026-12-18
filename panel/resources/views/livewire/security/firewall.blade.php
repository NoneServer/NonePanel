@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $active = $st['active'] ?? false;
    $svcPorts = ['ssh' => '22/tcp', 'http' => '80/tcp', 'https' => '443/tcp', 'dhcpv6-client' => '546/udp', 'ftp' => '21/tcp', 'smtp' => '25/tcp', 'dns' => '53'];
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Güvenlik duvarı') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Sunucuya dışarıdan hangi portlardan bağlanılabileceğini yönet. Listede olmayan her port kapalıdır. Bir portu yalnızca belirli bir IP ya da ağ için de açabilirsin.') }}</p>
        </div>
        <button type="button" wire:click="open('add')" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled(! $active)><x-icon name="plus" :size="18" />{{ __('Port aç') }}</button>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @elseif (! $active)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--warning)"><span style="color:var(--warning)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ __('Güvenlik duvarı (firewalld) çalışmıyor. Servisler sayfasından başlatabilirsin.') }}</div></div>
    @endif

    @if ($active)
        <section class="grid gap-3 sm:grid-cols-3">
            <a href="{{ route('security.block') }}" wire:navigate class="np-card np-rise flex items-center gap-3 !p-5">
                <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="shield" :size="18" /></span>
                <div><div class="text-[13px] np-muted">{{ __('Kara liste') }}</div><div class="text-lg font-bold">{{ count($st['block'] ?? []) }}</div></div></a>
            <a href="{{ route('security.allow') }}" wire:navigate class="np-card np-rise flex items-center gap-3 !p-5">
                <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--success-soft);color:var(--success)"><x-icon name="shield" :size="18" /></span>
                <div><div class="text-[13px] np-muted">{{ __('Beyaz liste') }}</div><div class="text-lg font-bold">{{ count($st['allow'] ?? []) }}</div></div></a>
            <a href="{{ route('security.ssh') }}" wire:navigate class="np-card np-rise flex items-center gap-3 !p-5">
                <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="terminal" :size="18" /></span>
                <div><div class="text-[13px] np-muted">{{ __('SSH portu') }}</div><div class="font-mono text-lg font-bold">{{ implode(', ', $st['ssh_ports'] ?? []) }}</div></div></a>
        </section>

        <section class="np-card !p-5">
            <h2 class="text-[15px] font-bold">{{ __('Açık servisler') }}</h2>
            <p class="mt-1 text-[13px] np-muted">{{ __('Kurulumla açılan standart servisler. SSH portu SSH ayarlarından değiştirilir.') }}</p>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($st['services'] ?? [] as $s)
                    <span class="np-badge inline-flex items-center gap-1.5" style="background:var(--surface-2)"><span class="font-semibold">{{ $s }}</span>@isset($svcPorts[$s])<span class="font-mono np-muted">{{ $svcPorts[$s] }}</span>@endisset</span>
                @endforeach
            </div>
        </section>

        <section class="flex flex-col gap-3">
            <h2 class="text-[15px] font-bold">{{ __('Açık portlar') }}</h2>
            @forelse ($st['ports'] ?? [] as $i => $p)
                <article wire:key="fp-{{ $p['port'] }}-{{ $p['proto'] }}-{{ $p['source'] }}" class="np-card np-rise grid items-center gap-4 !p-5 md:grid-cols-[minmax(0,1fr)_auto]">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-[17px] font-bold">{{ $p['port'] }}</span><span class="np-badge" style="background:var(--surface-2)">{{ strtoupper($p['proto']) }}</span>
                            @if ($p['source'])<span class="np-muted">←</span><span class="font-mono font-semibold">{{ $p['source'] }}</span>@else<span class="text-[13px] np-muted">{{ __('herkese açık') }}</span>@endif
                            @if ($p['role'] === 'panel')<span class="np-badge np-badge-warn">{{ __('panel') }}</span>@elseif ($p['role'] === 'user_panel')<span class="np-badge np-badge-warn">{{ __('müşteri paneli') }}</span>@elseif ($p['role'] === 'ssh')<span class="np-badge np-badge-warn">SSH</span>@endif
                        </div>
                        @if ($p['note'])<div class="mt-1 text-[13px] np-muted">{{ $p['note'] }}</div>@endif
                    </div>
                    <div class="flex justify-end">
                        @if ($p['protected'])
                            <span class="grid h-10 w-10 place-items-center rounded-xl np-muted" style="background:var(--surface-2)" title="{{ __('Kapatılırsa sunucuya erişim kaybolur') }}"><x-icon name="key" :size="17" /></span>
                        @else
                            <button type="button" wire:click="open('remove', {{ $i }})" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __(':p portunu kapat', ['p' => $p['port'].'/'.$p['proto']]) }}" title="{{ __('Kapat') }}"><x-icon name="trash" :size="17" /></button>
                        @endif
                    </div>
                </article>
            @empty
                <div class="np-card py-10 text-center text-sm np-muted">{{ __('Servisler dışında açık port yok.') }}</div>
            @endforelse
        </section>
    @endif

    @if ($modal)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[10vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="fw-{{ $modal }}">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="fw-title" class="np-rise w-full max-w-[520px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                @if ($modal === 'add')
                    <h2 id="fw-title" class="text-xl font-bold">{{ __('Port aç') }}</h2>
                    <div class="mt-5 flex flex-col gap-4">
                        <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_140px]">
                            <div class="flex flex-col gap-2"><label for="fw-port" class="text-[13px] font-semibold">{{ __('Port ya da aralık') }}</label>
                                <input id="fw-port" wire:model="port" class="np-input font-mono" placeholder="8080 / 8000-8100" autocomplete="off" autofocus></div>
                            <div class="flex flex-col gap-2"><label for="fw-proto" class="text-[13px] font-semibold">{{ __('Protokol') }}</label>
                                <select id="fw-proto" wire:model="proto" class="np-input"><option value="tcp">TCP</option><option value="udp">UDP</option></select></div>
                        </div>
                        {!! $err('port') !!}
                        <div class="flex flex-col gap-2"><label for="fw-src" class="text-[13px] font-semibold">{{ __('Yalnızca bu IP ya da ağa') }} <span class="font-normal np-muted">{{ __('(boş bırakırsan herkese açılır)') }}</span></label>
                            <input id="fw-src" wire:model="source" class="np-input font-mono" placeholder="203.0.113.7 / 203.0.113.0/24" autocomplete="off" spellcheck="false">{!! $err('source') !!}</div>
                        <div class="flex flex-col gap-2"><label for="fw-note" class="text-[13px] font-semibold">{{ __('Not') }} <span class="font-normal np-muted">{{ __('(isteğe bağlı)') }}</span></label>
                            <input id="fw-note" wire:model="note" class="np-input" maxlength="80" placeholder="{{ __('ör. Node.js uygulaması') }}">{!! $err('note') !!}</div>
                        <p class="rounded-xl px-3.5 py-2.5 text-[13px]" style="background:var(--warning-soft)">{{ __('Port açmak yalnızca güvenlik duvarına izin verir; o portta bir programın dinliyor olması gerekir. Veritabanı portlarını (3306, 5432) buradan açma; veritabanları için Uzaktan erişim sayfasını kullan.') }}</p>
                    </div>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">{{ \App\Support\Locale::c('Aç', 'port') }}</span><span wire:loading wire:target="save">{{ __('Uygulanıyor…') }}</span></button></div>
                @elseif ($target)
                    <h2 id="fw-title" class="text-xl font-bold">{{ __('Port kapatılsın mı?') }}</h2>
                    <p class="mt-2 text-sm np-muted">{!! \App\Support\Locale::html(':p portuna artık dışarıdan bağlanılamaz; açık bağlantılar sürer.', ['p' => '<span class="font-mono font-semibold" style="color:var(--text)">'.e($target['port'].'/'.$target['proto']).($target['source'] ? ' ← '.e($target['source']) : '').'</span>']) !!}</p>
                    {!! $err('port') !!}
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('Kapat') }}</button></div>
                @endif
            </form>
        </div>
    @endif
</div>
