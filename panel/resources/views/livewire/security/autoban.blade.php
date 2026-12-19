@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $srcName = ['ssh' => __('SSH / SFTP'), 'panel' => __('Panel girişi'), 'mail' => __('E-posta (IMAP, POP3, SMTP)'), 'webmail' => __('Webmail'), 'ftp' => __('FTP')];
    $skip = ['yerel adres' => __('yerel adres'), 'sunucunun kendi adresi' => __('sunucunun kendi adresi'), 'beyaz listede' => __('beyaz listede'), 'Cloudflare adresi' => __('Cloudflare adresi')];
    $dur = function (int $m) { return $m >= 1440 && $m % 1440 === 0 ? __(':n gün', ['n' => $m / 1440]) : ($m >= 60 && $m % 60 === 0 ? __(':n saat', ['n' => $m / 60]) : __(':n dakika', ['n' => $m])); };
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Otomatik engelleme') }}</h1>
        <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Art arda yanlış parola deneyen IP adresleri belirli bir süre kara listeye alınır; bu sürede sunucuya hiçbir yoldan bağlanamazlar. Aynı IP yeniden denerse süre her seferinde iki katına çıkar. Beyaz listedeki adresler ve sunucunun kendisi hiç engellenmez.') }}</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="grid gap-3 sm:grid-cols-3">
        <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Durum') }}</div><div class="mt-1 text-lg font-bold" style="color:{{ ($st['settings']['enabled'] ?? false) ? 'var(--success)' : 'var(--accent-text)' }}">{{ ($st['settings']['enabled'] ?? false) ? __('Açık') : __('Kapalı') }}</div></div>
        <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Şu an engelli (otomatik)') }}</div><div class="mt-1 text-lg font-bold">{{ $st['active'] ?? 0 }}</div></div>
        <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('İzlenen IP') }}</div><div class="mt-1 text-lg font-bold">{{ $st['watching'] ?? 0 }}</div></div>
    </section>

    <form wire:submit="save" class="np-card np-rise flex flex-col gap-5 !p-6">
        <label class="flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model="enabled" class="mt-1" @checked($enabled)>
            <span><span class="block text-sm font-semibold">{{ __('Otomatik engelleme açık') }}</span><span class="block text-[13px] np-muted">{{ __('Kapalıyken denemeler sayılmaz; var olan engeller süreleri dolunca kalkar.') }}</span></span></label>
        <div class="flex flex-col gap-3">
            @foreach ($rules as $k => $r)
                <div wire:key="ab-{{ $k }}" class="grid items-end gap-3 rounded-xl border px-4 py-3.5 sm:grid-cols-[180px_repeat(3,minmax(0,1fr))]" style="border-color:var(--border)">
                    <div class="text-sm font-semibold sm:pb-3">{{ $srcName[$k] ?? $k }}</div>
                    <div class="flex flex-col gap-1.5"><label for="ab-{{ $k }}-m" class="text-[12px] font-semibold np-muted">{{ __('Başarısız deneme') }}</label>
                        <input id="ab-{{ $k }}-m" type="number" min="2" max="100" wire:model="rules.{{ $k }}.max" class="np-input font-mono"></div>
                    <div class="flex flex-col gap-1.5"><label for="ab-{{ $k }}-w" class="text-[12px] font-semibold np-muted">{{ __('Süre içinde (dakika)') }}</label>
                        <input id="ab-{{ $k }}-w" type="number" min="1" max="1440" wire:model="rules.{{ $k }}.window" class="np-input font-mono"></div>
                    <div class="flex flex-col gap-1.5"><label for="ab-{{ $k }}-b" class="text-[12px] font-semibold np-muted">{{ __('Engel süresi (dakika)') }}</label>
                        <input id="ab-{{ $k }}-b" type="number" min="5" max="525600" wire:model="rules.{{ $k }}.ban" class="np-input font-mono"></div>
                </div>
            @endforeach
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model="escalate" class="mt-1" @checked($escalate)>
                <span><span class="block text-sm font-semibold">{{ __('Tekrar edende süreyi iki katına çıkar') }}</span><span class="block text-[13px] np-muted">{{ __('1 saat → 2 saat → 4 saat… (30 gün içindeki engeller sayılır)') }}</span></span></label>
            <div class="flex flex-col gap-2"><label for="ab-max" class="text-[13px] font-semibold">{{ __('En uzun engel (saat)') }}</label>
                <input id="ab-max" type="number" min="1" max="8760" wire:model="maxBanHours" class="np-input max-w-[200px] font-mono"></div>
        </div>
        <p class="text-[12px] np-muted">{!! \App\Support\Locale::html('Kendini engellememek için sabit IP\'ni :link ekleyebilirsin (şu an bağlandığın adres: :ip).', ['link' => '<a href="'.route('security.allow').'" class="underline">'.e(__('beyaz listeye')).'</a>', 'ip' => '<span class="font-mono">'.e($myIp).'</span>']) !!}</p>
        {!! $err('save') !!}
        <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('Kaydet') }}</button></div>
    </form>

    <section class="flex flex-col gap-3">
        <h2 class="text-[15px] font-bold">{{ __('Son olaylar') }}</h2>
        @forelse ($st['events'] ?? [] as $e)
            @php $b = $blocked[$e['ip']] ?? null; $still = $b && ($b['auto'] ?? false) && ! empty($b['expires']) && \Illuminate\Support\Carbon::parse($b['expires'])->isFuture(); @endphp
            <article wire:key="ev-{{ $e['ip'] }}-{{ $e['at'] }}" class="np-card flex flex-wrap items-center gap-4 !px-5 !py-3.5">
                <span class="grid h-9 w-9 place-items-center rounded-xl" style="background:{{ ($e['skipped'] ?? '') ? 'var(--surface-2)' : 'var(--accent-soft)' }};color:{{ ($e['skipped'] ?? '') ? 'inherit' : 'var(--accent-text)' }}"><x-icon name="shield" :size="16" /></span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2"><span class="font-mono font-bold">{{ $e['ip'] }}</span>@if ($e['country'] ?? '')<span class="np-badge" style="background:var(--surface-2)" title="{{ $e['country'] }}">{{ \App\Support\Country::name($e['country']) }}</span>@endif<span class="np-badge" style="background:var(--surface-2)">{{ $srcName[$e['source']] ?? $e['source'] }}</span>
                        @if ($e['skipped'] ?? '')<span class="np-badge" style="background:var(--surface-2)">{{ __('engellenmedi: :r', ['r' => $skip[$e['skipped']] ?? $e['skipped']]) }}</span>
                        @else<span class="np-badge np-badge-accent">{{ $dur($e['ban_min']) }}@if (($e['repeat'] ?? 0) > 1) · {{ __(':n. kez', ['n' => $e['repeat']]) }}@endif</span>@endif</div>
                    <div class="mt-0.5 text-[13px] np-muted">{{ \Illuminate\Support\Carbon::parse($e['at'])->timezone(config('app.timezone'))->translatedFormat('j M H:i') }} · {{ __(':n başarısız deneme', ['n' => $e['count']]) }}@if ($e['host'] ?? '') · <span class="font-mono">{{ $e['host'] }}</span>@endif@if ($e['users'] ?? []) · {{ __('denenen') }}: <span class="font-mono">{{ implode(', ', $e['users']) }}</span>@endif</div>
                </div>
                @if ($still)<button type="button" wire:click="unban('{{ $e['ip'] }}')" wire:loading.attr="disabled" class="np-btn !py-2 text-[13px]">{{ __('Engeli kaldır') }}</button>@endif
            </article>
        @empty
            <div class="np-card py-10 text-center text-sm np-muted">{{ __('Henüz otomatik engelleme olayı yok.') }}</div>
        @endforelse
    </section>
</div>
