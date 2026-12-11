@php $C = \App\Livewire\Server\Cron::class; @endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Zamanlanmış görevler') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Sunucuda root olarak belirli zamanlarda çalışan komutlar (cron).') }}</p>
        </div>
        <button type="button" wire:click="openAdd" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="plus" :size="18" />{{ __('Görev ekle') }}</button>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="flex flex-col gap-3">
        @forelse ($jobs as $j)
            @php $human = $C::describe($j['schedule']); @endphp
            <article wire:key="cj-{{ $j['id'] }}" class="np-card np-rise grid items-center gap-4 !p-5 md:grid-cols-[minmax(0,1fr)_auto]" @unless ($j['enabled']) style="opacity:.65" @endunless>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold">{{ $j['label'] ?: ($human ?? $j['schedule']) }}</span>
                        @unless ($j['enabled'])<span class="np-badge np-badge-off">{{ __('durduruldu') }}</span>@endunless
                    </div>
                    <div class="mt-1 flex flex-wrap gap-x-3 text-[13px] np-muted">
                        @if ($j['label'] && $human)<span>{{ $human }}</span>@endif
                        <span class="font-mono">{{ $j['schedule'] }}</span>
                    </div>
                    <code class="mt-2 block break-all rounded-lg px-3 py-2 font-mono text-[13px]" style="background:var(--surface-2)">{{ $j['command'] }}</code>
                </div>
                <div class="flex items-center gap-2 md:justify-end">
                    <button type="button" role="switch" aria-checked="{{ $j['enabled'] ? 'true' : 'false' }}" wire:click="toggle('{{ $j['id'] }}')" aria-label="{{ $j['enabled'] ? __('Durdur') : __('Etkinleştir') }}"
                        class="relative h-7 w-12 rounded-full transition-colors" style="background:{{ $j['enabled'] ? 'var(--success)' : 'var(--track)' }}">
                        <span class="absolute top-1 h-5 w-5 rounded-full bg-white transition-all" style="left:{{ $j['enabled'] ? '24px' : '4px' }}"></span>
                    </button>
                    <button type="button" wire:click="askDelete('{{ $j['id'] }}')" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __('Görevi sil') }}" title="{{ __('Sil') }}"><x-icon name="trash" :size="17" /></button>
                </div>
            </article>
        @empty
            <div class="np-card flex flex-col items-center gap-3 py-12 text-center">
                <div class="grid h-14 w-14 place-items-center rounded-2xl" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="refresh" :size="26" /></div>
                <h2 class="text-lg font-bold">{{ __('Henüz görev yok') }}</h2>
                <p class="max-w-sm text-sm np-muted">{{ __('Yedekleme, temizlik ya da bakım betiklerini belirli zamanlarda çalıştırmak için görev ekle.') }}</p>
            </div>
        @endforelse
    </section>

    @if ($system)
        <details class="np-card">
            <summary class="cursor-pointer text-lg font-bold">{{ __('Sistem görevleri') }} <span class="text-sm font-normal np-muted">{{ __('(paketlerin kurduğu, /etc/cron.d — salt okunur)') }}</span></summary>
            <div class="mt-4 flex flex-col gap-3">
                @foreach ($system as $f)
                    <div><div class="mb-1.5 font-mono text-[13px] font-semibold">{{ $f['file'] }}</div>
                        <pre class="overflow-x-auto rounded-lg px-3 py-2 font-mono text-[12px] np-muted" style="background:var(--surface-2)">{{ implode("\n", $f['lines']) }}</pre></div>
                @endforeach
            </div>
        </details>
    @endif

    @if ($adding)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[8vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="cron-add">
            <form wire:submit="add" role="dialog" aria-modal="true" aria-labelledby="ca-title" class="np-rise w-full max-w-[560px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="ca-title" class="text-xl font-bold">{{ __('Görev ekle') }}</h2>
                <p class="mt-1 text-sm np-muted">{{ __('Komut root olarak çalışır; yalnızca güvendiğin komutları ekle.') }}</p>

                <div class="mt-5 flex flex-col gap-2">
                    <label for="ca-preset" class="text-[13px] font-semibold">{{ __('Ne zaman?') }}</label>
                    <select id="ca-preset" wire:model.live="preset" class="np-input">
                        @foreach (['minute' => __('Birkaç dakikada bir'), 'hourly' => __('Her saat'), 'daily' => __('Her gün'), 'weekly' => __('Her hafta'), 'monthly' => __('Her ay'), 'reboot' => __('Sunucu her açıldığında'), 'custom' => __('Özel cron ifadesi')] as $k => $l)
                            <option value="{{ $k }}" @selected($preset === $k)>{{ __($l) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    @if ($preset === 'minute')
                        <div class="flex flex-col gap-2"><label for="ca-every" class="text-[13px] font-semibold">{{ __('Kaç dakikada bir') }}</label><input id="ca-every" type="number" min="1" max="59" wire:model.live.debounce.300ms="every" class="np-input font-mono">@error('every')<p class="text-[13px] font-semibold" style="color:var(--accent-text)">{{ $message }}</p>@enderror</div>
                    @elseif ($preset === 'hourly')
                        <div class="flex flex-col gap-2"><label for="ca-min" class="text-[13px] font-semibold">{{ __('Saatin kaçıncı dakikası') }}</label><input id="ca-min" type="number" min="0" max="59" wire:model.live.debounce.300ms="minute" class="np-input font-mono"></div>
                    @elseif ($preset === 'weekly')
                        <div class="flex flex-col gap-2"><label for="ca-wd" class="text-[13px] font-semibold">{{ __('Gün') }}</label><select id="ca-wd" wire:model.live="weekday" class="np-input">@foreach ($C::DAYS as $n => $d)<option value="{{ $n }}" @selected($weekday === $n)>{{ __($d) }}</option>@endforeach</select></div>
                    @elseif ($preset === 'monthly')
                        <div class="flex flex-col gap-2"><label for="ca-md" class="text-[13px] font-semibold">{{ __('Ayın günü') }}</label><input id="ca-md" type="number" min="1" max="28" wire:model.live.debounce.300ms="monthday" class="np-input font-mono">@error('monthday')<p class="text-[13px] font-semibold" style="color:var(--accent-text)">{{ $message }}</p>@enderror</div>
                    @elseif ($preset === 'custom')
                        <div class="flex flex-col gap-2 sm:col-span-2"><label for="ca-custom" class="text-[13px] font-semibold">{{ __('Cron ifadesi') }} <span class="font-normal np-muted">{{ __('(dakika saat gün ay haftanın-günü)') }}</span></label><input id="ca-custom" wire:model.live.debounce.400ms="custom" class="np-input font-mono" placeholder="*/15 8-18 * * 1-5" spellcheck="false">@error('custom')<p class="text-[13px] font-semibold" style="color:var(--accent-text)">{{ $message }}</p>@enderror</div>
                    @endif
                    @if (in_array($preset, ['daily', 'weekly', 'monthly'], true))
                        <div class="flex flex-col gap-2"><label for="ca-time" class="text-[13px] font-semibold">{{ __('Saat') }} <span class="font-normal np-muted">({{ config('app.timezone') }})</span></label><input id="ca-time" type="time" wire:model.live="time" class="np-input font-mono">@error('time')<p class="text-[13px] font-semibold" style="color:var(--accent-text)">{{ $message }}</p>@enderror</div>
                    @endif
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-2 rounded-xl px-3.5 py-2.5 text-[13px]" style="background:var(--info-soft)">
                    <span class="font-mono font-semibold">{{ $preview ?: '—' }}</span>
                    @if ($preview && ($d = $C::describe($preview)))<span class="np-muted">· {{ $d }}</span>@endif
                </div>

                <div class="mt-4 flex flex-col gap-2"><label for="ca-cmd" class="text-[13px] font-semibold">{{ __('Komut') }}</label>
                    <textarea id="ca-cmd" wire:model="command" rows="2" class="np-input !h-auto py-3 font-mono text-sm" placeholder="{{ __('/usr/local/bin/yedek.sh') }}" spellcheck="false"></textarea>
                    @error('command')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@else<p class="text-[12px] np-muted">{!! \App\Support\Locale::html('Tam yol kullan (ör. /usr/bin/php). Çıktı root\'a e-posta olarak gider; istemezsen sonuna :null ekle.', ['null' => '<span class="font-mono">&gt;/dev/null 2&gt;&amp;1</span>']) !!}</p>@enderror
                </div>
                <div class="mt-3 flex flex-col gap-2"><label for="ca-label" class="text-[13px] font-semibold">{{ __('Etiket') }} <span class="font-normal np-muted">{{ __('(isteğe bağlı)') }}</span></label><input id="ca-label" wire:model="label" maxlength="80" class="np-input" placeholder="{{ __('Gece yedeği') }}"></div>
                <div class="mt-3 flex flex-col gap-2"><label for="ca-otp" class="text-[13px] font-semibold">{{ __('İki adımlı doğrulama kodu') }}</label>
                    <input id="ca-otp" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" x-on:input="$el.value = $el.value.replace(/\D/g, '').slice(0, 6)" class="np-input font-mono text-lg tracking-[6px]">
                    @error('otp')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Ekle') }}</button></div>
            </form>
        </div>
    @endif

    @if ($deleting)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="cron-del">
            <div role="dialog" aria-modal="true" aria-labelledby="cd-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                @php $dj = collect($jobs)->firstWhere('id', $deleting); @endphp
                <h2 id="cd-title" class="text-xl font-bold">{{ __('Görev silinsin mi?') }}</h2>
                @if ($dj)<code class="mt-3 block break-all rounded-lg px-3 py-2 font-mono text-[13px]" style="background:var(--surface-2)">{{ $dj['schedule'] }} {{ $dj['command'] }}</code>@endif
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="destroy" class="np-btn np-btn-primary">{{ __('Sil') }}</button></div>
            </div>
        </div>
    @endif
</div>
