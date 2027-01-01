@php $L = \App\Support\LimitHelp::class; $mb = fn ($v) => $v >= 1024 ? rtrim(rtrim(\App\Support\Locale::num($v / 1024, 1), '0'), ',.').' GB' : $v.' MB'; @endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Paketler') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Hesapların kaynak sınırları. Düzenlerken paketi kullanan hesaplara da uygulayabilirsin.') }}</p>
        </div>
        <button type="button" wire:click="create" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="plus" :size="18" />{{ __('Yeni paket') }}</button>
    </section>

    <section class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
        @foreach ($packages as $p)
            <article wire:key="p-{{ $p->id }}" class="np-card np-rise flex flex-col gap-4">
                <div class="flex items-start gap-3">
                    <div class="grid h-11 w-11 flex-none place-items-center rounded-[14px]" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="box" :size="22" /></div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2"><h2 class="text-lg font-bold">{{ $p->label() }}</h2>@if ($p->is_default)<span class="np-badge np-badge-ok">{{ __('varsayılan') }}</span>@endif</div>
                        <p class="text-[13px] np-muted">{{ $p->blurb() ?: __('Açıklama yok') }}</p>
                    </div>
                </div>
                <dl class="grid grid-cols-3 gap-2 text-sm">
                    @foreach ([['Disk', $L::fmt('disk_mb', $p->disk_mb)], ['RAM', $L::fmt('memory_mb', $p->memory_mb)], ['CPU', $p->cpu_percent < 0 ? __('Sınırsız') : __(':n çk', ['n' => $p->cpu_percent / 100])], [__('Dosya'), $p->inodes < 0 ? __('Sınırsız') : __(':n B', ['n' => \App\Support\Locale::num($p->inodes / 1000, 0)])], [__('İşlem sınırı'), $L::fmt('tasks', $p->tasks)], ['PHP', $p->php_versions ? implode(', ', $p->php_versions) : __('tümü')]] as [$k, $v])
                        <div class="np-tile !p-3"><dt class="text-[12px] np-muted">{{ $k }}</dt><dd class="mt-0.5 font-mono font-semibold">{{ $v }}</dd></div>
                    @endforeach
                </dl>
                <div class="mt-auto flex items-center justify-between border-t pt-3.5" style="border-color:var(--border)">
                    <span class="text-[13px] np-muted">{{ __(':n hesap', ['n' => $p->accounts_count]) }}</span>
                    <div class="flex gap-2">
                        <button type="button" wire:click="edit({{ $p->id }})" class="np-btn inline-flex !h-10 items-center gap-1.5 !px-3.5 text-[13px]"><x-icon name="edit" :size="16" />{{ __('Düzenle') }}</button>
                        <button type="button" wire:click="askDelete({{ $p->id }})" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __(':u sil', ['u' => $p->name]) }}" title="{{ __('Sil') }}"><x-icon name="trash" :size="17" /></button>
                    </div>
                </div>
            </article>
        @endforeach
    </section>

    @if ($customs->isNotEmpty())
        <section class="flex flex-col gap-1">
            <h2 class="text-lg font-bold">{{ __('Hesaba özel sınırlar') }}</h2>
            <p class="text-[13px] np-muted">{{ __('Paket seçmeden açılan hesapların kendi sınırları. Seçim listelerinde görünmez; hesap silinince kendiliğinden kaldırılır.') }}</p>
        </section>
        <section class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
        @foreach ($customs as $p)
            <article wire:key="pc-{{ $p->id }}" class="np-card np-rise flex flex-col gap-4">
                <div class="flex items-start gap-3">
                    <div class="grid h-11 w-11 flex-none place-items-center rounded-[14px]" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="box" :size="22" /></div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2"><h2 class="text-lg font-bold">{{ $p->label() }}</h2>@if ($p->is_default)<span class="np-badge np-badge-ok">{{ __('varsayılan') }}</span>@endif</div>
                        <p class="text-[13px] np-muted">{{ $p->blurb() ?: __('Açıklama yok') }}</p>
                    </div>
                </div>
                <dl class="grid grid-cols-3 gap-2 text-sm">
                    @foreach ([['Disk', $L::fmt('disk_mb', $p->disk_mb)], ['RAM', $L::fmt('memory_mb', $p->memory_mb)], ['CPU', $p->cpu_percent < 0 ? __('Sınırsız') : __(':n çk', ['n' => $p->cpu_percent / 100])], [__('Dosya'), $p->inodes < 0 ? __('Sınırsız') : __(':n B', ['n' => \App\Support\Locale::num($p->inodes / 1000, 0)])], [__('İşlem sınırı'), $L::fmt('tasks', $p->tasks)], ['PHP', $p->php_versions ? implode(', ', $p->php_versions) : __('tümü')]] as [$k, $v])
                        <div class="np-tile !p-3"><dt class="text-[12px] np-muted">{{ $k }}</dt><dd class="mt-0.5 font-mono font-semibold">{{ $v }}</dd></div>
                    @endforeach
                </dl>
                <div class="mt-auto flex items-center justify-between border-t pt-3.5" style="border-color:var(--border)">
                    <span class="text-[13px] np-muted">{{ __(':n hesap', ['n' => $p->accounts_count]) }}</span>
                    <div class="flex gap-2">
                        <button type="button" wire:click="edit({{ $p->id }})" class="np-btn inline-flex !h-10 items-center gap-1.5 !px-3.5 text-[13px]"><x-icon name="edit" :size="16" />{{ __('Düzenle') }}</button>
                        <button type="button" wire:click="askDelete({{ $p->id }})" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __(':u sil', ['u' => $p->name]) }}" title="{{ __('Sil') }}"><x-icon name="trash" :size="17" /></button>
                    </div>
                </div>
            </article>
        @endforeach
    </section>
    @endif

    @if ($editing !== null)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[8vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.cancel()" wire:key="pkg-form">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="pf-title" class="np-rise w-full max-w-[560px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="pf-title" class="text-xl font-bold">{{ $editingCustom ? __('Hesaba özel sınırlar') : ($editing ? __('Paketi düzenle') : __('Yeni paket')) }}</h2>
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    @unless ($editingCustom)
                    <div class="flex flex-col gap-2 sm:col-span-2"><label for="pf-name" class="text-[13px] font-semibold">{{ __('Paket adı') }}</label><input id="pf-name" wire:model="form.name" class="np-input" maxlength="64" autofocus>@error('form.name')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                    <div class="flex flex-col gap-2 sm:col-span-2"><label for="pf-desc" class="text-[13px] font-semibold">{{ __('Açıklama') }}</label><input id="pf-desc" wire:model="form.description" class="np-input" maxlength="200"></div>
                    <details class="sm:col-span-2 rounded-xl px-4 py-3" style="background:var(--surface-2)" @if (filled($form['name_en'] ?? null) || filled($form['description_en'] ?? null) || $errors->has('form.name_en')) open @endif>
                        <summary class="cursor-pointer text-[13px] font-semibold">{{ __('İngilizce (isteğe bağlı)') }}</summary>
                        <p class="mt-1.5 text-[12px] np-muted">{{ __('Panel İngilizce kullanılırken gösterilir. Boş bırakılırsa Türkçesi görünür.') }}</p>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            <div class="flex flex-col gap-2"><label for="pf-name-en" class="text-[13px] font-semibold">{{ __('Ad (English)') }}</label><input id="pf-name-en" wire:model="form.name_en" class="np-input" maxlength="64" lang="en" placeholder="{{ __('ör. Starter') }}">@error('form.name_en')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                            <div class="flex flex-col gap-2"><label for="pf-desc-en" class="text-[13px] font-semibold">{{ __('Açıklama (English)') }}</label><input id="pf-desc-en" wire:model="form.description_en" class="np-input" maxlength="200" lang="en" placeholder="{{ __('ör. Single site, low traffic') }}"></div>
                        </div>
                    </details>
                    @php $bs = \App\Services\Billing::settings(); @endphp
                    <details class="sm:col-span-2 rounded-xl px-4 py-3" style="background:var(--surface-2)" @if (($form['for_sale'] ?? false) || $errors->has('priceMonthly') || $errors->has('priceYearly')) open @endif>
                        <summary class="cursor-pointer text-[13px] font-semibold">{{ __('Satış (faturalama)') }}</summary>
                        <p class="mt-1.5 text-[12px] np-muted">{{ $bs['price_mode'] === 'incl' ? __('Fiyatlar KDV dahil girilir (Faturalama ayarları).') : __('Fiyatlar KDV hariç girilir; KDV ödeme sırasında ayrıca eklenir (Faturalama ayarları).') }} {{ __('Para birimi: :c', ['c' => $bs['currency']]) }}</p>
                        <label class="mt-3 flex items-center gap-2.5 text-[13px] font-semibold"><input type="checkbox" wire:model="form.for_sale"> {{ __('Sipariş sayfasında satışta') }}</label>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            <div class="flex flex-col gap-2"><label for="pf-pm" class="text-[13px] font-semibold">{{ __('Aylık fiyat') }}</label><input id="pf-pm" wire:model="priceMonthly" inputmode="decimal" class="np-input font-mono" placeholder="99,90">@error('priceMonthly')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                            <div class="flex flex-col gap-2"><label for="pf-py" class="text-[13px] font-semibold">{{ __('Yıllık fiyat') }}</label><input id="pf-py" wire:model="priceYearly" inputmode="decimal" class="np-input font-mono" placeholder="999,00">@error('priceYearly')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                        </div>
                        <p class="mt-2 text-[12px] np-muted">{{ __('Boş bırakılan dönem satılmaz.') }}</p>
                    </details>
                    @endunless
                    <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2">
                        <p class="text-[13px] font-semibold">{{ __('Kaynak sınırları') }}</p>
                        <button type="button" wire:click="allUnlimited" class="text-[13px] font-semibold hover:underline" style="color:var(--accent-text)">{{ __('Disk, RAM, CPU, dosya ve işlem sınırını kaldır') }}</button>
                    </div>
                    @foreach (\App\Support\LimitHelp::FIELDS as $f => [$label, $hint])
                        @php $unl = in_array($f, \App\Support\LimitHelp::UNLIMITABLE, true); $isUnl = $unl && \App\Support\LimitHelp::unlimited($form[$f] ?? 0); @endphp
                        <div class="flex flex-col gap-2" wire:key="pf-{{ $f }}-{{ $isUnl ? 'u' : 'n' }}">
                            <div class="flex items-center gap-1.5"><label for="pf-{{ $f }}" class="text-[13px] font-semibold">{{ __($label) }}</label><x-info-tip :label="__($label)" :text="\App\Support\LimitHelp::text($f)" />
                                @if ($unl)<label class="ml-auto flex items-center gap-1.5 text-[12px] font-semibold np-muted"><input type="checkbox" class="h-4 w-4" style="accent-color:var(--accent)" wire:click="toggleUnlimited('{{ $f }}')" @checked($isUnl)> {{ __('Sınırsız') }}</label>@endif
                            </div>
                            @if ($isUnl)
                                <input id="pf-{{ $f }}" type="text" value="{{ __('Sınırsız') }}" disabled class="np-input font-mono" style="opacity:.7">
                            @else
                                <input id="pf-{{ $f }}" type="number" inputmode="numeric" wire:model="form.{{ $f }}" class="np-input font-mono">
                            @endif
                            @error('form.'.$f)<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@else<p class="text-[12px] np-muted">{{ __($hint) }}</p>@enderror
                        </div>
                    @endforeach
                    <fieldset class="flex flex-col gap-2 sm:col-span-2">
                        <legend class="mb-2 text-[13px] font-semibold">{{ __('Müşterinin seçebileceği PHP sürümleri') }}</legend>
                        <label class="flex items-center gap-2.5 text-sm"><input type="checkbox" wire:model.live="phpAll" class="h-[18px] w-[18px]" style="accent-color:var(--accent)">{{ __('Tüm kurulu sürümler') }} <span class="np-muted">{{ __('(yeni kurulanlar dahil)') }}</span></label>
                        @unless ($phpAll)
                            <div class="flex flex-wrap gap-2">
                                @foreach ($phpInstalled as $v)
                                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 font-mono text-sm" style="border-color:var(--border);background:var(--surface-2)"><input type="checkbox" wire:model="phpPick" value="{{ $v }}" class="h-4 w-4" style="accent-color:var(--accent)">{{ $v }}</label>
                                @endforeach
                            </div>
                        @endunless
                        @error('phpPick')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                    </fieldset>
                    @unless ($editingCustom)<label class="flex items-center gap-2.5 self-center text-sm font-semibold"><input type="checkbox" wire:model="form.is_default" class="h-[18px] w-[18px]" style="accent-color:var(--accent)">{{ __('Varsayılan paket') }}</label>@endunless
                    @php $using = $editing ? \App\Models\Account::where('package_id', $editing)->count() : 0; @endphp
                    @if ($using)
                        <label class="flex items-start gap-2.5 rounded-xl p-3.5 text-sm sm:col-span-2" style="background:var(--info-soft)"><input type="checkbox" wire:model="applyExisting" class="mt-0.5 h-[18px] w-[18px] flex-none" style="accent-color:var(--accent)"><span><strong>{{ __('Bu paketi kullanan :n hesaba da uygula.', ['n' => $using]) }}</strong> <span class="np-muted">{{ __('Yeni sınırlar hemen devreye girer. Disk kotasını hesabın kullandığından küçük yaparsan hesap yeni dosya yazamaz.') }}</span></span></label>
                    @endif
                </div>
                <div class="mt-6 flex justify-end gap-2.5">
                    <button type="button" wire:click="cancel" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Kaydet') }}</button>
                </div>
            </form>
        </div>
    @endif

    @if ($deletingPkg)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.cancel()" wire:key="pkg-del">
            <div role="dialog" aria-modal="true" aria-labelledby="pd-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <div class="grid h-12 w-12 place-items-center rounded-[14px]" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="trash" :size="24" /></div>
                <h2 id="pd-title" class="mb-2 mt-4 text-xl font-bold">{{ __(':s silinsin mi?', ['s' => $deletingPkg->label()]) }}</h2>
                <p class="text-sm leading-relaxed np-muted">@if ($deletingPkg->accounts_count) {{ __('Bu paketi :n hesap kullanıyor; silinemez.', ['n' => $deletingPkg->accounts_count]) }} @else {{ __('Paket kaldırılır. Mevcut hesaplar etkilenmez.') }} @endif</p>
                <div class="mt-6 flex justify-end gap-2.5">
                    <button type="button" wire:click="cancel" class="np-btn">{{ __('Vazgeç') }}</button>
                    @unless ($deletingPkg->accounts_count)<button type="button" wire:click="destroy" class="np-btn np-btn-primary">{{ __('Sil') }}</button>@endunless
                </div>
            </div>
        </div>
    @endif
</div>
