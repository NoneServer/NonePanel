@php
    $Q = \App\Livewire\Server\Quarantine::class;
    $kinds = ['account' => [__('Silinen hesabın dosyaları'), 'users'], 'database' => [__('Veritabanı yedeği'), 'db'], 'file' => [__('Kaldırılan dosya'), 'folder'], 'domain' => [__('Kaldırılan alan adı klasörü'), 'globe']];
    $del = collect($items)->firstWhere('id', $deleting);
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Karantina') }}</h1>
        <p class="mt-1.5 text-[15px] np-muted">{{ __('Silinen hesapların dosyaları, silinmeden önce alınan veritabanı yedekleri ve tutarlılık denetiminin kaldırdığı dosyalar burada bekler. Yalnızca root erişebilir.') }}</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <form wire:submit="saveRetention" class="np-card flex flex-wrap items-end gap-4">
        <div class="flex flex-col gap-2">
            <label for="q-days" class="text-[13px] font-semibold">{{ __('Saklama süresi (gün)') }}</label>
            <input id="q-days" type="number" min="0" max="365" wire:model="retention" value="{{ $retention }}" class="np-input w-[140px] font-mono">
        </div>
        <button type="submit" class="np-btn">{{ __('Kaydet') }}</button>
        <p class="min-w-[240px] flex-1 text-[13px] np-muted">{{ __('Süresi dolanlar günde bir kez kalıcı olarak silinir.') }} {!! \App\Support\Locale::html(':zero = otomatik silme yok (disk dolabilir). Toplam: :total', ['zero' => '<strong>0</strong>', 'total' => '<strong>'.e($Q::size($totalBytes)).'</strong>']) !!}</p>
        @error('retention')<p class="w-full text-[13px] font-semibold" style="color:var(--accent-text)">{{ $message }}</p>@enderror
    </form>

    <section class="flex flex-col gap-3">
        @forelse ($items as $it)
            <article wire:key="q-{{ $it['id'] }}" class="np-card np-rise grid items-center gap-4 !p-5 md:grid-cols-[minmax(0,1fr)_auto]">
                <div class="flex min-w-0 items-center gap-3.5">
                    <span class="grid h-10 w-10 flex-none place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon :name="$kinds[$it['kind']][1]" :size="18" /></span>
                    <div class="min-w-0">
                        <div class="break-all font-mono text-[14px] font-semibold">{{ $it['name'] }}</div>
                        <div class="mt-0.5 flex flex-wrap gap-x-3 text-[13px] np-muted">
                            <span>{{ $kinds[$it['kind']][0] }}</span>
                            <span>{{ $Q::size($it['bytes']) }}</span>
                            <span>{{ \Carbon\Carbon::parse($it['created'])->translatedFormat('j F Y H:i') }}</span>
                            @if (! empty($it['expires']))<span>{{ \Carbon\Carbon::parse($it['expires'])->isPast() ? __('bugün silinecek') : __(':t silinecek', ['t' => \Carbon\Carbon::parse($it['expires'])->diffForHumans()]) }}</span>@endif
                        </div>
                    </div>
                </div>
                <button type="button" wire:click="askDelete('{{ $it['id'] }}')" class="grid h-10 w-10 place-items-center justify-self-end rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __('Kalıcı sil') }}" title="{{ __('Kalıcı sil') }}"><x-icon name="trash" :size="17" /></button>
            </article>
        @empty
            <div class="np-card flex flex-col items-center gap-3 py-12 text-center">
                <div class="grid h-14 w-14 place-items-center rounded-2xl" style="background:var(--surface-2)"><x-icon name="folder" :size="26" /></div>
                <h2 class="text-lg font-bold">{{ __('Karantina boş') }}</h2>
            </div>
        @endforelse
    </section>
    <p class="text-[13px] np-muted">{!! \App\Support\Locale::html('Geri yükleme şimdilik elle yapılır: hesap klasörleri ve :ext yedekleri sunucuda :dir altındadır.', ['ext' => '<span class="font-mono">.sql.gz</span>', 'dir' => '<span class="font-mono">/home/.nonepanel-quarantine</span>']) !!}</p>

    @if ($del)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[16vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('deleting', null)" wire:key="q-del">
            <form wire:submit="destroy" role="dialog" aria-modal="true" aria-labelledby="qd-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="qd-title" class="text-xl font-bold">{{ __('Kalıcı olarak silinsin mi?') }}</h2>
                <p class="mt-2 text-sm np-muted"><span class="break-all font-mono font-semibold" style="color:var(--text)">{{ $del['name'] }}</span> ({{ $Q::size($del['bytes']) }}) {{ __('geri getirilemez şekilde silinir.') }}</p>
                <div class="mt-4 flex flex-col gap-2"><label for="qd-otp" class="text-[13px] font-semibold">{{ __('İki adımlı doğrulama kodu') }}</label>
                    <input id="qd-otp" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" x-on:input="$el.value = $el.value.replace(/\D/g, '').slice(0, 6)" class="np-input font-mono text-lg tracking-[6px]" autofocus>
                    @error('otp')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('deleting', null)" class="np-btn">{{ __('Vazgeç') }}</button><button type="submit" class="np-btn np-btn-primary">{{ __('Kalıcı sil') }}</button></div>
            </form>
        </div>
    @endif
</div>
