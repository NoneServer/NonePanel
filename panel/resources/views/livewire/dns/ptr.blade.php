@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
@endphp
<div class="flex flex-col gap-6" wire:init="check">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Ters DNS (PTR)') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Bir IP adresinin hangi ada ait olduğunu söyleyen kayıt. E-posta sunucuları gönderen IP\'nin ters kaydına bakar; ters kayıt yoksa ya da sunucu adıyla uyuşmuyorsa giden e-postalar spam\'e düşer ya da reddedilir.') }}</p>
        </div>
        <button type="button" wire:click="check" wire:loading.attr="disabled" class="np-btn inline-flex items-center gap-2"><x-icon name="refresh" :size="16" /><span wire:loading.remove wire:target="check">{{ __('Yeniden denetle') }}</span><span wire:loading wire:target="check">{{ __('Denetleniyor…') }}</span></button>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if (! $data)
        <div class="np-card py-12 text-center text-sm np-muted">{{ __('IP adreslerinin ters kayıtları internetten denetleniyor…') }}</div>
    @else
        <p class="text-[13px] np-muted">{!! \App\Support\Locale::html('Sunucu adı: :h — her genel IP\'nin ters kaydı bu adı göstermeli ve bu ad da aynı IP\'ye çözülmeli.', ['h' => '<span class="font-mono font-semibold" style="color:var(--text)">'.e($data['hostname']).'</span>']) !!}</p>
        <section class="flex flex-col gap-2.5">
            @foreach ($data['ips'] as $r)
                @php $good = $r['ptr'] && $r['forward_ok'] && $r['match_host']; @endphp
                <article wire:key="ptr-{{ $r['ip'] }}" class="np-card np-rise flex flex-col gap-3 !px-5 !py-4">
                    <div class="flex flex-wrap items-center gap-4">
                        <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:{{ $good ? 'var(--success-soft)' : ($r['public'] ? 'var(--warning-soft)' : 'var(--surface-2)') }};color:{{ $good ? 'var(--success)' : ($r['public'] ? 'var(--warning)' : 'inherit') }}"><x-icon name="{{ $good ? 'shield' : 'alert' }}" :size="18" /></span>
                        <div class="min-w-0 flex-1">
                            <div class="font-mono font-bold">{{ $r['ip'] }} @unless ($r['public'])<span class="np-badge ml-1" style="background:var(--surface-2)">{{ __('özel ağ') }}</span>@endunless</div>
                            <div class="text-[13px] np-muted">
                                @if ($r['ptr']){{ __('İnternetteki ters kayıt') }}: <span class="font-mono">{{ implode(', ', $r['ptr']) }}</span>
                                    · {{ $r['forward_ok'] ? __('ad bu IP\'ye çözülüyor') : __('ad bu IP\'ye çözülmüyor') }}
                                    · {{ $r['match_host'] ? __('sunucu adıyla aynı') : __('sunucu adından farklı') }}
                                @else{{ __('Ters kayıt yok') }}@endif
                            </div>
                        </div>
                        @if ($r['local_zone'] || $editIp !== $r['ip'])
                            <button type="button" wire:click="edit('{{ $r['ip'] }}')" class="np-btn !py-2 text-[13px]">{{ $r['local_zone'] ? __('Düzenle') : __('Bu sunucuda yönet') }}</button>
                        @endif
                    </div>
                    @if (! $good && $r['public'])
                        <div class="rounded-xl px-4 py-3 text-[13px]" style="background:var(--surface-2)">
                            {!! \App\Support\Locale::html('Ters kayıtları IP\'nin sahibi (sunucu sağlayıcın) yönetir. Sağlayıcının panelinde "Reverse DNS / rDNS / PTR" bölümünden :ip için :h yaz ya da destekten iste. :h adının A kaydı da bu IP\'yi göstermeli.', ['ip' => '<span class="font-mono">'.e($r['ip']).'</span>', 'h' => '<span class="font-mono">'.e($data['hostname']).'</span>']) !!}
                        </div>
                    @endif
                    @if ($editIp === $r['ip'])
                        <form wire:submit="save" class="flex flex-col gap-2 rounded-xl border px-4 py-3" style="border-color:var(--border)">
                            <p class="text-[12px] np-muted">{!! \App\Support\Locale::html('Bu sunucuda :z ters bölgesi oluşturulur. Yalnızca sağlayıcın bu ters alanı sana devretmişse (ör. kendi IP bloğun) internette etkili olur; değilse sağlayıcının panelini kullan.', ['z' => '<span class="font-mono">'.e(implode('.', array_slice(explode('.', $r['reverse_for']), 1))).'</span>']) !!}</p>
                            <div class="flex flex-wrap items-center gap-2">
                                <input wire:model="editHost" class="np-input max-w-[360px] font-mono" placeholder="{{ $data['hostname'] }}" aria-label="{{ __('Ters kayıt adı') }}" spellcheck="false">
                                <button type="submit" class="np-btn np-btn-primary !py-2 text-[13px]" wire:loading.attr="disabled">{{ __('Kaydet') }}</button>
                                <button type="button" wire:click="$set('editIp', null)" class="np-btn !py-2 text-[13px]">{{ __('Vazgeç') }}</button>
                            </div>
                            {!! $err('editHost') !!}
                        </form>
                    @endif
                </article>
            @endforeach
        </section>
    @endif
</div>
