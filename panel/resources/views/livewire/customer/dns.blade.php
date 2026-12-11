<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('DNS kayıtları') }}</h1>
        <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('Alan adlarının DNS kayıtları: e-posta (MX, SPF, DKIM), Google ya da Microsoft doğrulama kodları, alt alan adlarını başka sunuculara yönlendirme. Değişiklikler birkaç dakika içinde yayılır.') }}</p>
    </section>
    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif
    <section class="flex flex-col gap-2.5">
        @forelse ($zones as $z)
            <article wire:key="z-{{ $z['zone'] }}" class="np-card np-rise flex flex-wrap items-center gap-3 !p-5">
                <span class="grid h-9 w-9 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="dns" :size="16" /></span>
                <span class="font-bold">{{ $z['zone'] }}</span>
                @if ($z['exists'])
                    <span class="text-[13px] np-muted">{{ __(':n kayıt kümesi', ['n' => $z['records']]) }}</span>
                    <a href="{{ route('u.dns.zone', ['zone' => $z['zone']]) }}" wire:navigate class="ml-auto np-btn !py-2 text-[13px]">{{ __('Kayıtları düzenle') }}</a>
                @else
                    <span class="ml-auto text-[13px] np-muted">{{ __('Bu alan adının DNS\'i bu sunucuda tutulmuyor.') }}</span>
                @endif
            </article>
        @empty
            <div class="np-card py-10 text-center text-sm np-muted">{{ __('Alan adı yok.') }}</div>
        @endforelse
    </section>
</div>
