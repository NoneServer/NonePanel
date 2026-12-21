@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $fmt = fn ($t) => \Illuminate\Support\Carbon::parse($t)->timezone(config('app.timezone'))->translatedFormat('j M Y H:i');
    $presets = \App\Livewire\Customer\Cron::PRESETS;
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Zamanlanmış görevler') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('Belirlediğin zamanlarda kendiliğinden çalışan komutlar (cron). Görevler hesabının kullanıcısıyla, paketinin kaynak sınırları içinde çalışır; çıktısı logs/cron.log dosyasına eklenir. Bir görev en fazla 1 saat sürer.') }}</p>
        </div>
        <button type="button" wire:click="open('add')" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled(count($jobs) >= $max)><x-icon name="plus" :size="16" />{{ __('Görev ekle') }}</button>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="flex flex-col gap-2.5">
        @forelse ($jobs as $j)
            <article wire:key="c-{{ $j['id'] }}" class="np-card np-rise flex flex-wrap items-center gap-4 !p-5" style="{{ $j['enabled'] ? '' : 'opacity:.65' }}">
                <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="clock" :size="18" /></span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold">{{ $j['label'] ?: __('Görev') }}</span>
                        <span class="np-badge font-mono" style="background:var(--surface-2)">{{ $j['schedule'] }}</span>
                        <span class="text-[12px] np-muted">{{ \App\Support\CronText::describe($j['schedule']) }}</span>
                        @unless ($j['enabled'])<span class="np-badge" style="background:var(--surface-2)">{{ __('kapalı') }}</span>@endunless
                    </div>
                    <div class="mt-1 truncate font-mono text-[13px] np-muted" title="{{ $j['command'] }}">{{ $j['command'] }}</div>
                    <div class="mt-1 text-[12px] np-muted">
                        @if ($j['last_run'] ?? null)
                            {{ __('Son çalışma: :t', ['t' => $fmt($j['last_run'])]) }} ·
                            <span style="color:{{ ($j['last_exit'] ?? 0) === 0 ? 'var(--success)' : 'var(--accent-text)' }}">{{ ($j['last_exit'] ?? 0) === 0 ? __('başarılı') : __('çıkış kodu :c', ['c' => $j['last_exit']]) }}</span>
                            · {{ __(':s sn', ['s' => $j['last_secs'] ?? 0]) }}
                        @else
                            {{ __('Henüz çalışmadı') }}
                        @endif
                        @if ($j['enabled'] && ($nx = \App\Support\CronText::next($j['schedule'], 1)))
                            · {{ __('Sonraki: :t', ['t' => $nx[0]->translatedFormat('j M H:i')]) }} <span class="np-muted">({{ $nx[0]->diffForHumans() }})</span>
                        @endif
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="runNow('{{ $j['id'] }}')" class="np-btn !py-2 text-[13px]">{{ __('Şimdi çalıştır') }}</button>
                    <button type="button" wire:click="toggle('{{ $j['id'] }}')" class="np-btn !py-2 text-[13px]">{{ $j['enabled'] ? __('Durdur') : __('Etkinleştir') }}</button>
                    <button type="button" wire:click="open('edit', '{{ $j['id'] }}')" class="np-btn !px-2.5 !py-2" aria-label="{{ __('Düzenle') }}"><x-icon name="edit" :size="15" /></button>
                    <button type="button" wire:click="open('delete', '{{ $j['id'] }}')" class="np-btn !px-2.5 !py-2" aria-label="{{ __('Sil') }}"><x-icon name="trash" :size="15" /></button>
                </div>
            </article>
        @empty
            <div class="np-card flex flex-col items-center gap-2 py-12 text-center">
                <span class="np-muted"><x-icon name="clock" :size="32" /></span>
                <h2 class="text-lg font-bold">{{ __('Henüz görev yok') }}</h2>
                <p class="max-w-[520px] text-sm np-muted">{{ __('Örneğin sitenin zamanlanmış işleri, bir rapor ya da yedek betiği için görev ekleyebilirsin. Görev eklerken hazır şablonlardan başlayabilirsin.') }}</p>
            </div>
        @endforelse
    </section>
    <p class="flex flex-wrap items-center gap-2 text-[13px] np-muted"><x-icon name="list" :size="15" />{{ __('Görevlerin çıktısı:') }} <span class="font-mono">~/logs/cron.log</span>
        @if ($canFiles)· <a href="{{ route('u.files', ['yol' => 'logs']) }}" wire:navigate class="underline">{{ __('Dosya yöneticisinde aç') }}</a>@endif</p>

    @if (in_array($modal, ['add', 'edit'], true))
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[8vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-c">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="c-title" class="np-rise w-full max-w-[600px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="c-title" class="text-xl font-bold">{{ $modal === 'edit' ? __('Görevi düzenle') : __('Görev ekle') }}</h2>
                <div class="mt-5 flex flex-col gap-4">
                    <div class="flex flex-col gap-1.5"><label for="c-label" class="text-[12px] font-semibold np-muted">{{ __('Ad (isteğe bağlı)') }}</label>
                        <input id="c-label" wire:model="label" maxlength="80" class="np-input" placeholder="{{ __('ör. Günlük rapor') }}"></div>
                    <div class="flex flex-col gap-1.5"><span class="text-[12px] font-semibold np-muted">{{ __('Hazır şablon (isteğe bağlı)') }}</span>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach (\App\Livewire\Customer\Cron::TEMPLATES as $tk => [$tl, , $td])
                                <button type="button" wire:click="template('{{ $tk }}')" class="np-chip" title="{{ __($td) }}">{{ __($tl) }}</button>
                            @endforeach
                        </div></div>
                    <div class="flex flex-col gap-1.5"><label for="c-pre" class="text-[12px] font-semibold np-muted">{{ __('Ne sıklıkla') }}</label>
                        <select id="c-pre" wire:model.live="preset" class="np-input">
                            @foreach ($presets as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach
                            <option value="custom">{{ __('Özel zamanlama') }}</option>
                        </select></div>
                    @if ($preset === 'custom')
                        <div class="grid grid-cols-5 gap-2">
                            @foreach ([__('Dakika'), __('Saat'), __('Ayın günü'), __('Ay'), __('Haftanın günü')] as $i => $pl)
                                <div class="flex flex-col gap-1"><label for="c-p{{ $i }}" class="text-[11px] font-semibold np-muted">{{ $pl }}</label>
                                    <input id="c-p{{ $i }}" wire:model.live.debounce.400ms="parts.{{ $i }}" class="np-input !h-11 text-center font-mono" spellcheck="false" autocomplete="off"></div>
                            @endforeach
                        </div>
                        <p class="-mt-1 text-[12px] leading-relaxed np-muted">{{ __('* = her biri · */10 = her 10 birimde · 1-5 = aralık · 1,15 = liste. Haftanın günü: 0 pazar, 1 pazartesi … 6 cumartesi.') }}</p>
                    @endif
                    <div class="np-cronbox">
                        <div class="flex flex-wrap items-center gap-2"><span class="font-mono text-[13px] font-bold">{{ $schedule }}</span><span class="text-[13px] font-semibold">→ {{ $desc }}</span></div>
                        @if ($nextRuns)
                            <div class="mt-1.5 flex flex-wrap gap-x-3 gap-y-1 text-[12px] np-muted"><span>{{ __('Sonraki çalışmalar:') }}</span>@foreach ($nextRuns as $d)<span class="font-mono">{{ $d->translatedFormat('j M D H:i') }}</span>@endforeach</div>
                        @else
                            <div class="mt-1.5 text-[12px]" style="color:var(--accent-text)">{{ __('Bu ifade geçerli değil; beş alanı kontrol et.') }}</div>
                        @endif
                    </div>
                    <div class="flex flex-col gap-1.5"><label for="c-cmd" class="text-[12px] font-semibold np-muted">{{ __('Komut') }}</label>
                        <textarea id="c-cmd" wire:model="command" rows="3" class="np-input !h-auto py-3 font-mono text-[13px]" spellcheck="false" placeholder="{{ $php }} {{ $home }}/public_html/gorev.php"></textarea>
                        <span class="text-[12px] np-muted">{{ __('Komut hesabının klasöründe, hesabının kullanıcısıyla çalışır. PHP için :p kullan. Cron\'da % işareti \% olarak yazılmalı.', ['p' => $php]) }}</span></div>
                    {!! $err('modal') !!}
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('Kaydet') }}</button>
                </div>
            </form>
        </div>
    @elseif ($modal === 'delete')
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-d">
            <div role="dialog" aria-modal="true" aria-labelledby="d-title" class="np-rise w-full max-w-[440px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="d-title" class="text-xl font-bold">{{ __('Görevi sil') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Görev bir daha çalışmaz. Günlükteki eski çıktılar silinmez.') }}</p>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="doDelete" class="np-btn np-btn-primary">{{ __('Sil') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
