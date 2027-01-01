@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $badge = ['pending' => 'np-badge-warn', 'paid' => 'np-badge-warn', 'completed' => 'np-badge-ok', 'failed' => 'np-badge-accent', 'cancelled' => 'np-badge-off'];
    $fmt = fn ($t) => $t ? $t->timezone(config('app.timezone'))->translatedFormat('j M Y H:i') : '—';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Siparişler') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('Sipariş sayfasından, müşteri panelinden ve API\'den gelen siparişler. Kartla ödenenler ödeme kuruluşundan doğrulanınca kendiliğinden tamamlanır; havaleyi ödemeyi gördükten sonra sen onaylarsın.') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($enabled)<a href="{{ \App\Support\Panel::userPublicUrl('/satin-al') }}" target="_blank" rel="noopener" class="np-btn inline-flex items-center gap-2"><x-icon name="external" :size="16" />{{ __('Sipariş sayfası') }}</a>@endif
            <button type="button" wire:click="openLink" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="plus" :size="16" />{{ __('Ödeme bağlantısı') }}</button>
        </div>
    </section>
    @unless ($enabled)
        <div class="np-card text-[14px]" style="border-color:var(--warning)">{!! \App\Support\Locale::html('Faturalama kapalı. Açmak, ödeme yöntemlerini ve KDV\'yi ayarlamak için :link.', ['link' => '<a href="'.e(route('billing.settings')).'" wire:navigate class="font-semibold underline">'.e(__('Faturalama ayarları')).'</a>']) !!}</div>
    @endunless
    @unless (\App\Services\Alerts::mailConfigured())
        <div class="np-card flex items-center gap-3 !py-4 text-[14px]" style="border-color:var(--warning)"><span style="color:var(--warning)"><x-icon name="alert" :size="20" /></span>
            <p>{{ __('SMTP sunucusu girilmediği için müşterilere sipariş, ödeme ve hesap açılış e-postaları gitmiyor; sana da e-posta bildirimi gelmiyor.') }} <a href="{{ route('notifications.settings') }}" wire:navigate class="font-semibold underline">{{ __('E-posta ayarları') }}</a></p></div>
    @endunless

    <section class="flex flex-wrap items-center gap-2">
        <button type="button" wire:click="$set('status', '')" class="np-btn !py-1.5 text-[13px] {{ $status === '' ? 'np-btn-primary' : '' }}">{{ __('Tümü') }}</button>
        @foreach (\App\Models\Order::STATUSES as $k => $l)
            <button type="button" wire:click="$set('status', '{{ $k }}')" class="np-btn !py-1.5 text-[13px] {{ $status === $k ? 'np-btn-primary' : '' }}">{{ __($l) }} <span class="font-mono text-[11.5px] opacity-70">{{ $counts[$k] ?? 0 }}</span></button>
        @endforeach
        <span class="flex-1"></span>
        <input type="search" wire:model.live.debounce.400ms="q" class="np-input !w-auto min-w-[240px]" placeholder="{{ __('Sipariş no, alan adı, e-posta') }}" aria-label="{{ __('Ara') }}">
    </section>

    <section class="flex flex-col gap-2.5">
        @forelse ($orders as $o)
            <article wire:key="o-{{ $o->id }}" class="np-card flex flex-wrap items-center gap-x-5 gap-y-2 !p-4">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2"><button type="button" wire:click="$set('viewing', {{ $o->id }})" class="font-mono font-semibold hover:underline">{{ $o->number }}</button>
                        <span class="np-badge {{ $badge[$o->status] ?? '' }}">{{ __(\App\Models\Order::STATUSES[$o->status] ?? $o->status) }}</span>
                        @if ($o->error)<span class="np-badge np-badge-accent" title="{{ $o->error }}">{{ __('hata') }}</span>@elseif ($o->notice)<span class="np-badge np-badge-warn" title="{{ $o->notice }}">{{ __('uyarı') }}</span>@endif</div>
                    <div class="mt-0.5 text-[13px] np-muted">{{ $o->kind === 'renew' ? __('Yenileme') : __('Yeni hesap') }} · {{ $o->package_name }} · {{ $o->period === 'yearly' ? __('yıllık') : __('aylık') }} · <span class="font-mono">{{ $o->domain }}</span> · {{ $o->customer['email'] ?? '' }} · {{ $fmt($o->created_at) }}</div>
                </div>
                <div class="text-right"><div class="font-mono font-bold">{{ \App\Services\Billing::money($o->total, $o->currency) }}</div><div class="text-[12px] np-muted">{{ \App\Models\Order::METHODS[$o->method] ?? '—' }}</div></div>
                <div class="flex gap-2">
                    @if ($o->status === 'pending')
                        <button type="button" wire:click="ask('paid', {{ $o->id }})" class="np-btn !py-2 text-[13px]">{{ __('Ödendi olarak işaretle') }}</button>
                        <button type="button" wire:click="ask('cancel', {{ $o->id }})" class="np-btn !py-2 text-[13px]">{{ __('İptal') }}</button>
                    @elseif ($o->status === 'paid')
                        <button type="button" wire:click="ask('retry', {{ $o->id }})" class="np-btn np-btn-primary !py-2 text-[13px]">{{ __('Yeniden dene') }}</button>
                    @endif
                </div>
            </article>
        @empty
            <div class="np-card flex flex-col items-center gap-2 py-12 text-center"><span class="np-muted"><x-icon name="card" :size="32" /></span><h2 class="text-lg font-bold">{{ __('Sipariş yok') }}</h2></div>
        @endforelse
        {{ $orders->links() }}
    </section>

    @if ($view)
        @php $c = $view->customer; @endphp
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[8vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('viewing', null)" wire:key="o-view">
            <div role="dialog" aria-modal="true" aria-labelledby="ov-t" class="np-rise w-full max-w-[560px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="ov-t" class="text-xl font-bold">{{ $view->number }}</h2>
                <dl class="mt-4 grid grid-cols-[auto_1fr] gap-x-5 gap-y-2 text-[13.5px]">
                    <dt class="np-muted">{{ __('Durum') }}</dt><dd>{{ __(\App\Models\Order::STATUSES[$view->status] ?? $view->status) }}@if ($view->error) · <span style="color:var(--accent-text)">{{ $view->error }}</span>@endif</dd>
                    @if ($view->notice)<dt class="np-muted">{{ __('Uyarı') }}</dt><dd style="color:var(--warning)">{{ $view->notice }}</dd>@endif
                    <dt class="np-muted">{{ __('Müşteri') }}</dt><dd>{{ $c['name'] ?? '' }}@if (! empty($c['company'])) · {{ $c['company'] }}@endif<br><span class="np-muted">{{ $c['email'] ?? '' }} · {{ $c['phone'] ?? '' }}</span></dd>
                    <dt class="np-muted">{{ __('Adres') }}</dt><dd>{{ $c['address'] ?? '' }} {{ $c['city'] ?? '' }} {{ $c['country'] ?? '' }}</dd>
                    @if (! empty($c['tax_id']))<dt class="np-muted">{{ __('TC/VKN') }}</dt><dd class="font-mono">{{ $c['tax_id'] }} {{ $c['tax_office'] ?? '' }}</dd>@endif
                    <dt class="np-muted">{{ __('Tutar') }}</dt><dd class="font-mono">{{ \App\Services\Billing::money($view->net, $view->currency) }} + {{ __('KDV') }} {{ \App\Services\Billing::money($view->vat, $view->currency) }} = <b>{{ \App\Services\Billing::money($view->total, $view->currency) }}</b></dd>
                    <dt class="np-muted">{{ __('Ödeme') }}</dt><dd>{{ \App\Models\Order::METHODS[$view->method] ?? '—' }}@if ($view->provider_ref) · <span class="font-mono text-[12px]">{{ $view->provider_ref }}</span>@endif</dd>
                    <dt class="np-muted">{{ __('Kaynak') }}</dt><dd>{{ ['shop' => __('Sipariş sayfası'), 'panel' => __('Müşteri paneli'), 'api' => 'API', 'admin' => __('Yönetici')][$view->source] ?? $view->source }} · <span class="font-mono">{{ $view->ip }}</span></dd>
                    <dt class="np-muted">{{ __('Zaman') }}</dt><dd>{{ $fmt($view->created_at) }}@if ($view->paid_at) · {{ __('ödendi') }} {{ $fmt($view->paid_at) }}@endif</dd>
                    @if ($view->account)<dt class="np-muted">{{ __('Hesap') }}</dt><dd class="font-mono">{{ $view->account->username }}</dd>@endif
                </dl>
                <div class="mt-5 flex flex-wrap gap-2.5">
                    <x-copy-field :value="\App\Services\Billing::orderUrl($view)" :label="__('Sipariş bağlantısı')" />
                    <button type="button" wire:click="$set('viewing', null)" class="np-btn">{{ __('Kapat') }}</button>
                </div>
            </div>
        </div>
    @endif

    @if ($pending)
        @php $pk = $pending['kind']; @endphp
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('pending', null)" wire:key="o-confirm">
            <form wire:submit="confirm" role="dialog" aria-modal="true" aria-labelledby="oc-t" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="oc-t" class="text-xl font-bold">{{ ['paid' => __('Ödeme alındı olarak işaretlensin mi?'), 'retry' => __('Sipariş yeniden denensin mi?'), 'cancel' => __('Sipariş iptal edilsin mi?')][$pk] }}</h2>
                <p class="mt-2 text-sm np-muted">{{ ['paid' => __('Yalnızca ödemeyi hesabında gördüysen onayla. Yeni hesap hemen açılır ya da süre uzar; müşteriye e-posta gider.'), 'retry' => __('Ödenmiş ama tamamlanamamış sipariş için hesap açma ya da süre uzatma yeniden denenir.'), 'cancel' => __('Müşteri bu siparişle artık ödeme yapamaz.')][$pk] }}</p>
                @if ($pk === 'paid')
                    <div class="mt-4 flex flex-col gap-1.5"><label for="oc-otp" class="text-[12px] font-semibold np-muted">{{ __('İki adımlı doğrulama kodu') }}</label>
                        <input id="oc-otp" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="np-input font-mono text-lg tracking-[6px]" autofocus>{!! $err('otp') !!}</div>
                @endif
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('pending', null)" class="np-btn">{{ __('Vazgeç') }}</button><button type="submit" class="np-btn np-btn-primary">{{ __('Onayla') }}</button></div>
            </form>
        </div>
    @endif

    @if ($linkOpen)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[12vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('linkOpen', false)" wire:key="o-link">
            <form wire:submit="makeLink" role="dialog" aria-modal="true" aria-labelledby="ol-t" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="ol-t" class="text-xl font-bold">{{ __('Ödeme bağlantısı') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Bir hesabın süresini uzatmak için sipariş oluşturur ve bağlantısını müşteriye e-postayla gönderir. Ödeme alınınca süre kendiliğinden uzar.') }}</p>
                @if ($linkUrl)
                    <div class="mt-4"><x-copy-field :value="$linkUrl" :label="__('Sipariş bağlantısı')" /></div>
                @else
                    <div class="mt-4 flex flex-col gap-1.5"><label for="ol-a" class="text-[12px] font-semibold np-muted">{{ __('Hesap') }}</label>
                        <select id="ol-a" wire:model="linkAccount" class="np-input"><option value="">—</option>@foreach ($accounts as $u => $d)<option value="{{ $u }}">{{ $d }} ({{ $u }})</option>@endforeach</select>{!! $err('linkAccount') !!}</div>
                    <div class="mt-3 flex gap-4 text-[13.5px]"><label class="flex items-center gap-2"><input type="radio" wire:model="linkPeriod" value="monthly"> {{ __('1 ay') }}</label><label class="flex items-center gap-2"><input type="radio" wire:model="linkPeriod" value="yearly"> {{ __('1 yıl') }}</label></div>
                @endif
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('linkOpen', false)" class="np-btn">{{ $linkUrl ? __('Kapat') : __('Vazgeç') }}</button>@unless ($linkUrl)<button type="submit" class="np-btn np-btn-primary">{{ __('Oluştur ve gönder') }}</button>@endunless</div>
            </form>
        </div>
    @endif
</div>
