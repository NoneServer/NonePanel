@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $tpl = $tab === 'template';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ $tpl ? __('Kayıt şablonu') : __('Nameserver ayarları') }}</h1>
        <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ $tpl
            ? __('Yeni bir hesap, ek alan adı ya da DNS bölgesi açıldığında yazılacak kayıtlar. Var olan bölgeler değişmez.')
            : __('Bu sunucunun DNS\'te hangi adlarla görüneceği. Alan adı firmalarında müşterilerin yazacağı nameserver\'lar bunlar.') }}</p>
    </section>

    <div class="flex gap-1.5 self-start rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)" role="tablist">
        <a href="{{ route('dns.nameservers') }}" wire:navigate role="tab" aria-selected="{{ $tpl ? 'false' : 'true' }}" class="rounded-[10px] px-4 py-2 text-sm font-semibold" style="{{ $tpl ? '' : 'background:var(--surface-2)' }}">{{ __('Nameserver') }}</a>
        <a href="{{ route('dns.templates') }}" wire:navigate role="tab" aria-selected="{{ $tpl ? 'true' : 'false' }}" class="rounded-[10px] px-4 py-2 text-sm font-semibold" style="{{ $tpl ? 'background:var(--surface-2)' : '' }}">{{ __('Kayıt şablonu') }}</a>
    </div>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <form wire:submit="save" class="flex flex-col gap-5">
        @if (! $tpl)
            <section class="np-card flex flex-col gap-4 !p-6">
                <h2 class="text-[15px] font-bold">{{ __('Nameserver\'lar') }}</h2>
                @foreach ($nameservers as $i => $n)
                    <div wire:key="ns-{{ $i }}" class="grid items-end gap-3 sm:grid-cols-[minmax(0,1fr)_200px_auto]">
                        <div class="flex flex-col gap-2"><label for="ns-n-{{ $i }}" class="text-[13px] font-semibold">{{ __('Ad') }} {{ $i + 1 }}</label>
                            <input id="ns-n-{{ $i }}" wire:model="nameservers.{{ $i }}.name" class="np-input font-mono" placeholder="ns{{ $i + 1 }}.ornek.com" autocomplete="off" spellcheck="false"></div>
                        <div class="flex flex-col gap-2"><label for="ns-i-{{ $i }}" class="text-[13px] font-semibold">{{ __('IP adresi') }}</label>
                            <input id="ns-i-{{ $i }}" wire:model="nameservers.{{ $i }}.ip" class="np-input font-mono" placeholder="{{ $status['server_ip'] ?? '' }}" autocomplete="off"></div>
                        <button type="button" wire:click="removeNs({{ $i }})" class="grid h-11 w-11 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" @disabled(count($nameservers) < 2) aria-label="{{ __('Kaldır') }}"><x-icon name="trash" :size="16" /></button>
                    </div>
                @endforeach
                <div><button type="button" wire:click="addNs" class="np-btn inline-flex items-center gap-2 !py-2 text-[13px]" @disabled(count($nameservers) >= 6)><x-icon name="plus" :size="14" />{{ __('Nameserver ekle') }}</button></div>
                <div class="rounded-xl px-4 py-3 text-[13px]" style="background:var(--surface-2)">
                    <div class="font-semibold">{{ __('Nameserver\'ları çalışır hale getirmek') }}</div>
                    <ol class="mt-1.5 list-decimal space-y-1 pl-5 np-muted">
                        <li>{{ __('Nameserver adları kendi alan adının altındaysa (ör. ns1.ornek.com), ornek.com\'u aldığın firmanın panelinde "Child nameserver / Glue kaydı" bölümünden ns1 ve ns2 için bu sunucunun IP adresini kaydet.') }}</li>
                        <li>{{ __('ornek.com\'un DNS bölgesinde ns1 ve ns2 için A kayıtları bu sunucunun IP\'sini göstermeli (bölge bu sunucudaysa DNS bölgeleri sayfasından ekle).') }}</li>
                        <li>{{ __('Müşteri alan adlarında nameserver olarak bu adları yazınca kayıtlar bu sunucudan yanıtlanır.') }}</li>
                    </ol>
                    <p class="mt-2 np-muted">{{ __('İki nameserver aynı IP\'yi gösteriyorsa sunucu kapandığında alan adları çözülmez; ikinci bir sunucu için ileride İkincil DNS kullanılacak.') }}</p>
                </div>
            </section>
            <section class="np-card grid gap-4 !p-6 sm:grid-cols-2">
                <div class="flex flex-col gap-2"><label for="dns-hm" class="text-[13px] font-semibold">{{ __('Sorumlu e-posta (SOA)') }}</label>
                    <input id="dns-hm" wire:model="hostmaster" type="email" class="np-input" placeholder="{{ __('boşsa hostmaster@<alan adı>') }}" autocomplete="off">
                    <p class="text-[12px] np-muted">{{ __('DNS sorunlarında ulaşılacak adres; kayıtlarda görünür.') }}</p></div>
                <div class="flex flex-col gap-2"><label for="dns-ttl" class="text-[13px] font-semibold">{{ __('Varsayılan TTL (saniye)') }}</label>
                    <input id="dns-ttl" wire:model="defaultTtl" type="number" min="60" max="604800" class="np-input font-mono">
                    <p class="text-[12px] np-muted">{{ __('Kayıtların önbellekte tutulma süresi. 3600 (1 saat) çoğu durum için uygun.') }}</p></div>
                <label class="flex cursor-pointer items-start gap-3 sm:col-span-2">
                    <input type="checkbox" wire:model="autoZone" class="mt-1" @checked($autoZone)>
                    <span><span class="block text-sm font-semibold">{{ __('Hesap ve ek alan adı açılınca DNS bölgesini kendiliğinden oluştur') }}</span>
                        <span class="block text-[13px] np-muted">{{ __('Alt alan adı eklenince üst bölgeye A kaydı da eklenir; silinince kaldırılır.') }}</span></span>
                </label>
            </section>
        @else
            <section class="np-card flex flex-col gap-3 !p-6">
                <p class="text-[13px] np-muted">{!! \App\Support\Locale::html('Yer tutucular: :ip hesabın (ya da sunucunun) IPv4 adresi, :domain alan adı. SOA ve NS kayıtları Nameserver ayarlarından kendiliğinden eklenir.', ['ip' => '<span class="font-mono">{ip}</span>', 'domain' => '<span class="font-mono">{domain}</span>']) !!}</p>
                <div class="hidden grid-cols-[150px_110px_minmax(0,1fr)_110px_44px] gap-2 px-1 text-[12px] font-semibold uppercase tracking-wide np-muted md:grid">
                    <span>{{ __('Ad') }}</span><span>{{ __('Tür') }}</span><span>{{ __('Değer') }}</span><span>TTL</span><span></span>
                </div>
                @foreach ($template as $i => $t)
                    <div wire:key="tp-{{ $i }}" class="grid items-center gap-2 md:grid-cols-[150px_110px_minmax(0,1fr)_110px_44px]">
                        <input wire:model="template.{{ $i }}.name" class="np-input font-mono" aria-label="{{ __('Ad') }}" spellcheck="false">
                        <select wire:model="template.{{ $i }}.type" class="np-input" aria-label="{{ __('Tür') }}">@foreach (\App\Livewire\Dns\Settings::TYPES as $ty)<option value="{{ $ty }}" @selected($t['type'] === $ty)>{{ $ty }}</option>@endforeach</select>
                        <input wire:model="template.{{ $i }}.content" class="np-input font-mono text-[13px]" aria-label="{{ __('Değer') }}" spellcheck="false">
                        <input wire:model="template.{{ $i }}.ttl" type="number" min="0" max="604800" class="np-input font-mono" aria-label="TTL" title="{{ __('0 = varsayılan TTL') }}">
                        <button type="button" wire:click="removeRow({{ $i }})" class="grid h-11 w-11 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __('Kaldır') }}"><x-icon name="trash" :size="16" /></button>
                    </div>
                @endforeach
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="addRow" class="np-btn inline-flex items-center gap-2 !py-2 text-[13px]"><x-icon name="plus" :size="14" />{{ __('Satır ekle') }}</button>
                    <button type="button" wire:click="defaults" class="np-btn !py-2 text-[13px]">{{ __('Varsayılanlara dön') }}</button>
                </div>
            </section>
        @endif
        {!! $err('save') !!}
        <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">{{ __('Kaydet') }}</span><span wire:loading wire:target="save">{{ __('Kaydediliyor…') }}</span></button></div>
    </form>
</div>
