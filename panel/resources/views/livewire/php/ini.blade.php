<div class="flex flex-col gap-5">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('php.ini ayarları') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Sürümün tüm siteleri için varsayılanlar. Kaydedince PHP kesintisiz yeniden yüklenir; hatalı bir değer PHP\'yi bozarsa otomatik geri alınır.') }}</p>
        </div>
        <a href="{{ route('php.versions') }}" wire:navigate class="np-btn inline-flex items-center">{{ __('Sürümler') }}</a>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <div class="flex flex-wrap items-center gap-3">
        <div class="flex gap-1.5 overflow-x-auto rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)" role="tablist" aria-label="{{ __('PHP sürümü') }}">
            @foreach ($installed as $v)
                <button type="button" role="tab" aria-selected="{{ $version === $v ? 'true' : 'false' }}" wire:click="$set('version', '{{ $v }}')" class="rounded-[10px] px-3.5 py-2 font-mono text-sm font-semibold"
                    style="{{ $version === $v ? 'background:var(--accent-soft);color:var(--accent-text)' : 'color:var(--text-muted)' }}">{{ $v }}</button>
            @endforeach
        </div>
        <div class="flex gap-1.5 rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)" role="tablist" aria-label="{{ __('Düzenleme biçimi') }}">
            @foreach (['form' => __('Form'), 'text' => __('Metin düzenleyici')] as $k => $l)
                <button type="button" role="tab" aria-selected="{{ $mode === $k ? 'true' : 'false' }}" wire:click="$set('mode', '{{ $k }}')" class="rounded-[10px] px-3.5 py-2 text-sm font-semibold"
                    style="{{ $mode === $k ? 'background:var(--surface-2);color:var(--text)' : 'color:var(--text-muted)' }}">{{ __($l) }}</button>
            @endforeach
        </div>
    </div>

    @if ($mode === 'text')
        @include('livewire.php.partials.ini-text')
    @elseif ($settings)
    <form wire:submit="save" class="flex flex-col gap-4" wire:loading.class="opacity-60" wire:target="version">
        @foreach (\App\Livewire\Php\Ini::GROUPS as $group => $keys)
            <section class="np-card">
                <h2 class="mb-4 text-lg font-bold">{{ __($group) }}</h2>
                <div class="grid gap-x-6 gap-y-5 md:grid-cols-2">
                    @foreach ($keys as $k => [$label, $help])
                        @continue(! isset($settings[$k]))
                        @php $s = $settings[$k]; $id = 'ini-'.str_replace('.', '-', $k); @endphp
                        <div class="flex flex-col gap-2" wire:key="ini-{{ $version }}-{{ $k }}">
                            <div class="flex items-center justify-between gap-2">
                                <label for="{{ $id }}" class="text-[13px] font-semibold">{{ __($label) }} <span class="font-mono font-normal np-muted">{{ $k }}</span></label>
                                @if ($s['override'] !== '')
                                    <button type="button" wire:click="resetKey('{{ $k }}')" class="text-[12px] font-semibold" style="color:var(--accent-text)" title="{{ __('Panelin değerini kaldır, php.ini\'deki değere dön') }}">{{ __('Varsayılana dön') }}</button>
                                @endif
                            </div>
                            @if (! $s['available'])
                                <div class="np-input flex items-center text-sm np-muted">{!! \App\Support\Locale::html('Eklenti kurulu değil — :link', ['link' => '<a href="'.e(route('php.extensions', ['surum' => $version, 'ara' => 'opcache', 'goster' => 'all'])).'" wire:navigate class="ml-1 underline">'.e(__('kur')).'</a>']) !!}</div>
                            @elseif ($s['kind'] === 'bool')
                                <div class="grid grid-cols-2 gap-2">
                                    @foreach (['On' => __('Açık'), 'Off' => __('Kapalı')] as $val => $txt)
                                        <label class="cursor-pointer rounded-xl border-2 px-3 py-2.5 text-center text-sm font-semibold" style="border-color:{{ ($form[$k] ?? '') === $val ? 'var(--accent)' : 'var(--border)' }};background:{{ ($form[$k] ?? '') === $val ? 'var(--accent-soft)' : 'var(--surface-2)' }}">
                                            <input type="radio" wire:model.live="form.{{ $k }}" value="{{ $val }}" class="sr-only" @checked(($form[$k] ?? '') === $val)>{{ $txt }}
                                        </label>
                                    @endforeach
                                </div>
                            @else
                                <input id="{{ $id }}" wire:model="form.{{ $k }}" value="{{ $form[$k] ?? '' }}" class="np-input font-mono" autocomplete="off" spellcheck="false" @if ($s['kind'] === 'int') inputmode="numeric" @endif>
                            @endif
                            @error('form.'.$k)<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@else<p class="text-[12px] np-muted">{{ __($help) }}@if ($s['override'] !== '') <span style="color:var(--info)">{{ __('· panelde değiştirildi') }}</span>@endif</p>@enderror
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
        <div class="np-savebar sticky bottom-24 z-10 flex justify-end lg:bottom-4">
            <button type="submit" class="np-btn np-btn-primary h-[50px] px-6 text-base" style="box-shadow:var(--shadow-float)" wire:loading.attr="disabled" wire:target="save">{{ __('Kaydet') }}</button>
        </div>
    </form>
    @endif
</div>
