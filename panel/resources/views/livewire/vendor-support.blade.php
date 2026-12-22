{{-- NonePanel ürün desteği (karar #145) --}}
@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $st = ['open' => [__('Yanıt bekleniyor'), 'np-badge-off'], 'answered' => [__('Yanıtlandı'), 'np-badge-ok'], 'closed' => [\App\Support\Locale::c('Kapalı', 'talep'), 'np-badge-off']];
    $fmt = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->timezone(config('app.timezone'))->translatedFormat('j M Y H:i') : '';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('NonePanel desteği') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('NonePanel\'in kendisiyle ilgili bir hata, soru ya da öneri için NonePanel ekibine yaz. Yanıtlar burada görünür ve bildirim olarak gelir. Müşterilerinin sana açtığı talepler "Destek talepleri" sayfasındadır.') }}</p>
        </div>
        <button type="button" wire:click="compose" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="plus" :size="16" />{{ __('Yeni mesaj') }}</button>
    </section>

    <div class="grid gap-5 lg:grid-cols-[320px_minmax(0,1fr)]">
        <nav class="np-card flex flex-col gap-1 self-start !p-3" aria-label="{{ __('Taleplerim') }}">
            @forelse ($tickets as $t)
                <button type="button" wire:click="open({{ $t->id }})" wire:key="vt-{{ $t->id }}" class="np-docs-li text-left {{ $current && $current->id === $t->id ? '!bg-[var(--surface-2)]' : '' }}">
                    <span class="flex items-center gap-2"><span class="min-w-0 flex-1 truncate font-semibold">{{ $t->subject }}</span>@if ($t->unread)<span class="h-2 w-2 flex-none rounded-full" style="background:var(--accent)" aria-label="{{ __('yeni yanıt') }}"></span>@endif</span>
                    <span class="mt-0.5 flex items-center gap-2 text-[12px] np-muted"><span>#{{ $t->remote_id }}</span>·<span>{{ $st[$t->status][0] ?? $t->status }}</span>·<span>{{ $t->updated_at->diffForHumans() }}</span></span>
                </button>
            @empty
                <p class="px-3 py-6 text-center text-[13px] np-muted">{{ __('Henüz mesajın yok.') }}</p>
            @endforelse
        </nav>

        <div class="min-w-0">
            @if ($composing)
                <form wire:submit="send" class="np-card np-rise flex flex-col gap-4 !p-6">
                    <h2 class="text-[18px] font-bold">{{ __('NonePanel ekibine yaz') }}</h2>
                    <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_200px]">
                        <div class="flex flex-col gap-1.5"><label for="vs-s" class="text-[13px] font-semibold">{{ __('Konu') }}</label><input id="vs-s" wire:model="subject" maxlength="150" class="np-input">{!! $err('subject') !!}</div>
                        <div class="flex flex-col gap-1.5"><label for="vs-c" class="text-[13px] font-semibold">{{ __('Tür') }}</label>
                            <select id="vs-c" wire:model="category" class="np-input">@foreach ($cats as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
                    </div>
                    <div class="flex flex-col gap-1.5"><label for="vs-m" class="text-[13px] font-semibold">{{ __('Mesaj') }}</label>
                        <textarea id="vs-m" wire:model="message" rows="8" maxlength="10000" class="np-input !h-auto py-3" placeholder="{{ __('Ne oldu, ne bekliyordun, nasıl tekrarlanır? Hata iletisi varsa aynen yaz.') }}"></textarea>{!! $err('message') !!}</div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="flex flex-col gap-1.5"><label for="vs-n" class="text-[13px] font-semibold">{{ __('Adın') }}</label><input id="vs-n" wire:model="name" maxlength="80" class="np-input"></div>
                        <div class="flex flex-col gap-1.5"><label for="vs-e" class="text-[13px] font-semibold">{{ __('Yanıt için e-posta') }}</label><input id="vs-e" type="email" wire:model="email" maxlength="190" class="np-input">{!! $err('email') !!}</div>
                    </div>
                    @if ($preview)
                        <details class="rounded-2xl border p-4 text-[13px]" style="border-color:var(--border);background:var(--surface-2)">
                            <summary class="cursor-pointer font-semibold">{{ __('Mesajla birlikte gönderilecek sistem bilgisi') }}</summary>
                            <p class="mt-2 np-muted">{{ __('Sorunu hızlı bulmak için eklenir. Alan adı, sunucu adı, IP, parola ya da müşteri bilgisi gönderilmez.') }}</p>
                            <dl class="mt-3 grid grid-cols-[140px_1fr] gap-y-1">
                                @foreach ($preview as $k => $v)<dt class="np-muted">{{ $k }}</dt><dd class="break-words font-mono text-[12px]">{{ is_array($v) ? implode(', ', $v) : $v }}</dd>@endforeach
                            </dl>
                        </details>
                    @endif
                    <div class="flex justify-end gap-2"><button type="button" wire:click="$set('composing', false)" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="send" class="np-btn np-btn-primary">{{ __('Gönder') }}</button></div>
                </form>
            @elseif ($current)
                <section class="np-card np-rise flex flex-col gap-4 !p-6">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-[12px] np-muted">#{{ $current->remote_id }} · {{ __($cats[$current->category] ?? $current->category) }}</div>
                            <h2 class="mt-1 text-[20px] font-bold">{{ $current->subject }}</h2>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="np-badge {{ $st[$current->status][1] ?? 'np-badge-off' }}">{{ $st[$current->status][0] ?? $current->status }}</span>
                            <button type="button" wire:click="check" wire:loading.attr="disabled" wire:target="check" class="np-btn inline-flex !h-9 items-center gap-1.5 !py-0 text-[13px]"><x-icon name="refresh" :size="14" />{{ __('Yanıtları denetle') }}</button>
                            @if ($current->status !== 'closed')<button type="button" wire:click="$set('confirmClose', true)" class="np-btn !h-9 !py-0 text-[13px]">{{ __('Kapat') }}</button>@endif
                        </div>
                    </div>
                    <div class="flex flex-col gap-3">
                        @foreach ($current->messages ?? [] as $m)
                            <div class="rounded-2xl p-4 {{ $m['from'] === 'support' ? '' : 'sm:ml-12' }}" style="background:{{ $m['from'] === 'support' ? 'var(--accent-soft)' : 'var(--surface-2)' }}">
                                <div class="mb-1.5 flex items-center justify-between gap-2 text-[12px]"><span class="font-semibold">{{ $m['from'] === 'support' ? __('NonePanel ekibi') : __('Sen') }}</span><span class="np-muted">{{ $fmt($m['at'] ?? null) }}</span></div>
                                <div class="whitespace-pre-wrap break-words text-[14px] leading-relaxed">{{ $m['body'] }}</div>
                            </div>
                        @endforeach
                    </div>
                    @if ($current->synced_at)<p class="text-[12px] np-muted">{{ __('Son denetim: :t', ['t' => $current->synced_at->diffForHumans()]) }}</p>@endif
                    @if ($current->status !== 'closed')
                        <form wire:submit="sendReply" class="flex flex-col gap-2">
                            <textarea wire:model="reply" rows="4" maxlength="10000" class="np-input !h-auto py-3" placeholder="{{ __('Yanıtın…') }}" aria-label="{{ __('Yanıt') }}"></textarea>{!! $err('reply') !!}
                            <div class="flex justify-end"><button type="submit" wire:loading.attr="disabled" wire:target="sendReply" class="np-btn np-btn-primary">{{ __('Yanıtla') }}</button></div>
                        </form>
                    @else
                        <p class="text-[13px] np-muted">{{ __('Bu talep kapalı. Yeni bir konu için "Yeni mesaj"ı kullan.') }}</p>
                    @endif
                </section>
            @else
                <div class="np-card np-rise flex flex-col items-center gap-3 py-14 text-center">
                    <span class="np-docs-cic"><x-icon name="mail" :size="20" /></span>
                    <h2 class="text-lg font-bold">{{ __('NonePanel ekibine ulaş') }}</h2>
                    <p class="max-w-[520px] text-sm np-muted">{{ __('Hata bildirimi, soru ya da öneri gönderebilirsin. Önce kullanım kılavuzuna bakmak çoğu soruyu hemen yanıtlar.') }}</p>
                    <div class="flex gap-2"><a href="{{ route('help') }}" wire:navigate class="np-btn inline-flex items-center">{{ __('Kılavuzu aç') }}</a><button type="button" wire:click="compose" class="np-btn np-btn-primary">{{ __('Yeni mesaj') }}</button></div>
                </div>
            @endif
        </div>
    </div>

    @if ($confirmClose)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[16vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('confirmClose', false)" wire:key="vs-close">
            <div role="dialog" aria-modal="true" aria-labelledby="vs-ct" class="np-rise w-full max-w-[440px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="vs-ct" class="text-xl font-bold">{{ __('Talep kapatılsın mı?') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Sorun çözüldüyse kapat. Yazışma burada kalır.') }}</p>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('confirmClose', false)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="closeTicket" class="np-btn np-btn-primary">{{ __('Kapat') }}</button></div>
            </div>
        </div>
    @endif
</div>
