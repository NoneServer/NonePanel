@php
    $modalC = 'np-rise w-full max-w-[520px] rounded-3xl border p-7';
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $full = $limit !== -1 && $used >= $limit;
@endphp
{{-- np-rise transform kullanır; modal bölümün içinde kalırsa "fixed" konumu bölüme göre olur, bu yüzden dışarıda --}}
<div>
<section class="np-card np-rise flex flex-col gap-4 !p-6" id="uzaktan-erisim">
    <div class="flex flex-wrap items-start gap-3">
        <div class="min-w-0 flex-1">
            <h2 class="text-[18px] font-bold">{{ __('Uzaktan erişim') }}</h2>
            <p class="mt-1 max-w-[760px] text-[13px] np-muted">{{ __('Veritabanına sunucu dışından (ör. kendi bilgisayarındaki HeidiSQL, DBeaver ya da başka bir sunucudaki uygulama) bağlanmak için kaynağın IP adresine izin ver. Yalnızca izin verdiğin adresler bağlanabilir; herkese açmak mümkün değil.') }}</p>
        </div>
        @if ($limit !== 0)
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="open('add', -1, true)" class="np-btn !py-2 text-[13px]" @disabled($full || ! $users)>{{ __('Bu bilgisayarın IP\'sine izin ver') }}</button>
                <button type="button" wire:click="open('add')" class="np-btn np-btn-primary !py-2 text-[13px]" @disabled($full || ! $users)>{{ __('İzin ekle') }}</button>
            </div>
        @endif
    </div>

    @if ($error)
        <p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $error }}</p>
    @elseif ($limit === 0)
        <p class="text-[13px] np-muted">{{ __('Paketin uzaktan veritabanı erişimi içermiyor; gerekiyorsa hizmet sağlayıcınla görüş.') }}</p>
    @else
        <div class="flex flex-wrap gap-x-6 gap-y-1 text-[13px]">
            <span><span class="np-muted">{{ __('Sunucu') }}:</span> <span class="font-mono font-semibold">{{ $host ?: '—' }}</span></span>
            <span><span class="np-muted">{{ __('Port') }}:</span> <span class="font-mono font-semibold">3306</span></span>
            <span><span class="np-muted">{{ __('Kullanılan izin') }}:</span> <span class="font-semibold">{{ $used }} / {{ $limit === -1 ? '∞' : $limit }}</span></span>
            <span><span class="np-muted">{{ __('Bu bilgisayarın IP\'si') }}:</span> <span class="font-mono">{{ $myIp }}</span></span>
        </div>
        @if (! $users)
            <p class="text-[13px] np-muted">{{ __('Önce bir veritabanı kullanıcısı oluştur.') }}</p>
        @endif
        @if ($rules)
            <div class="overflow-x-auto">
                <table class="w-full text-[13px]">
                    <thead><tr class="text-left np-muted"><th class="py-2 pr-4 font-semibold">{{ __('Kullanıcı') }}</th><th class="py-2 pr-4 font-semibold">{{ __('IP ya da ağ') }}</th><th class="py-2 pr-4 font-semibold">{{ __('Not') }}</th><th class="py-2 pr-4 font-semibold">{{ __('Bitiş') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($rules as $i => $r)
                            <tr wire:key="rr-{{ $r['user'] }}-{{ $r['source'] }}" class="border-t" style="border-color:var(--border)">
                                <td class="py-2 pr-4 font-mono">{{ $r['user'] }}</td>
                                <td class="py-2 pr-4 font-mono">{{ ! empty($r['anywhere']) ? __('Her yerden (yönetici)') : $r['source'] }}</td>
                                <td class="py-2 pr-4 np-muted">{{ $r['note'] ?? '' }}</td>
                                <td class="py-2 pr-4 np-muted">{{ ! empty($r['expires']) ? \Carbon\Carbon::parse($r['expires'])->timezone(config('app.timezone'))->translatedFormat('j M Y H:i') : __('Süresiz') }}</td>
                                <td class="py-2 text-right">@if (empty($r['anywhere']))<button type="button" wire:click="open('remove', {{ $i }})" class="np-btn !h-8 !px-3 !py-0 text-[12px]">{{ __('Kaldır') }}</button>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="text-[13px] np-muted">{{ __('Henüz izin yok; veritabanların yalnızca bu sunucudaki sitelerden erişilebilir.') }}</p>
        @endif
    @endif

</section>

    @if ($modal)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[12vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="ra-modal">
            <div role="dialog" aria-modal="true" aria-labelledby="ra-title" class="{{ $modalC }}" style="{{ $mstyle }}" x-trap.noscroll="true">
                @if ($modal === 'add')
                    <h2 id="ra-title" class="text-xl font-bold">{{ __('Uzaktan erişim izni') }}</h2>
                    <div class="mt-4 flex flex-col gap-4">
                        <div class="flex flex-col gap-1.5"><label for="ra-u" class="text-[13px] font-semibold">{{ __('Veritabanı kullanıcısı') }}</label>
                            <select id="ra-u" wire:model="mUser" class="np-input font-mono">@foreach ($users as $u)<option value="{{ $u }}">{{ $u }}</option>@endforeach</select>
                            @error('mUser')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                        <div class="flex flex-col gap-1.5"><label for="ra-s" class="text-[13px] font-semibold">{{ __('IP ya da ağ') }}</label>
                            <input id="ra-s" wire:model="mSource" class="np-input font-mono" placeholder="203.0.113.7 {{ __('ya da') }} 203.0.113.0/24" spellcheck="false" autocomplete="off">
                            <span class="text-[12px] np-muted">{{ __('Tek adres ya da en fazla /16 genişliğinde bir ağ (IPv4). Evdeki internet IP\'n değişebilir; değişirse izni güncelle.') }}</span>
                            @error('mSource')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                        <div class="flex flex-col gap-1.5"><label for="ra-h" class="text-[13px] font-semibold">{{ __('Süre') }}</label>
                            <select id="ra-h" wire:model="mHours" class="np-input">@foreach (\App\Livewire\Customer\RemoteAccess::DURATIONS as $h => $l)<option value="{{ $h }}">{{ __($l) }}</option>@endforeach</select></div>
                        <div class="flex flex-col gap-1.5"><label for="ra-n" class="text-[13px] font-semibold">{{ __('Not (isteğe bağlı)') }}</label>
                            <input id="ra-n" wire:model="mNote" maxlength="80" class="np-input" placeholder="{{ __('ör. ofis bilgisayarı') }}"></div>
                    </div>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="button" wire:click="add" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="add">{{ __('İzin ver') }}</button></div>
                @elseif ($modal === 'remove' && $target)
                    <h2 id="ra-title" class="text-xl font-bold">{{ __('İzin kaldırılsın mı?') }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __(':u kullanıcısı :s adresinden artık bağlanamaz; o adresten açık bağlantılar kapatılır.', ['u' => $target['user'], 's' => $target['source']]) }}</p>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="button" wire:click="remove" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="remove">{{ __('Kaldır') }}</button></div>
                @endif
            </div>
        </div>
    @endif
</div>
