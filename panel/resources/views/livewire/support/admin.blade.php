@php
    use App\Models\SupportTicket as T;
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $badge = fn ($s) => match ($s) { 'open' => 'np-badge-warn', 'answered' => 'np-badge-ok', default => 'np-badge-off' };
    $label = fn ($s) => match ($s) { 'open' => __('Yanıt bekliyor'), 'answered' => __('Müşteride'), default => \App\Support\Locale::c('Kapalı', 'talep') };
    $prio = fn ($p) => match ($p) { 'high' => 'np-badge-accent', 'low' => 'np-badge-off', default => '' };
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Destek talepleri') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Müşterilerin kendi panellerinden açtığı talepler. Yanıtın müşteriye e-postayla bildirilir; iç notları müşteri görmez. Yanıtlanmış ve :d gün ses çıkmayan talep kendiliğinden kapanır.', ['d' => \App\Services\Support::AUTOCLOSE_DAYS]) }}</p>
        </div>
    </section>

    @if ($t)
        <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_280px]">
            <section class="np-card np-rise flex min-w-0 flex-col gap-5 !p-6">
                <div class="flex flex-wrap items-start gap-3">
                    <button type="button" wire:click="back" class="np-btn !h-9 !px-3 text-[13px]" aria-label="{{ __('Taleplere dön') }}">←</button>
                    <div class="min-w-0 flex-1">
                        <h2 class="text-[18px] font-bold">{{ $t->subject }}</h2>
                        <div class="mt-1 flex flex-wrap gap-x-3 text-[13px] np-muted"><span class="font-mono">{{ $t->number() }}</span><span>{{ __(T::CATEGORIES[$t->category] ?? '') }}</span><span>{{ $t->created_at->translatedFormat('j F Y H:i') }}</span></div>
                    </div>
                    <span class="np-badge {{ $badge($t->status) }}">{{ $label($t->status) }}</span>
                </div>
                @include('livewire.support._thread', ['admin' => true])
                <form wire:submit="send" class="flex flex-col gap-3 border-t pt-4" style="border-color:var(--border)">
                    <label for="sa-r" class="text-[12px] font-semibold np-muted">{{ $internal ? __('İç not (müşteri görmez)') : __('Yanıt') }}</label>
                    <textarea id="sa-r" wire:model="reply" rows="5" maxlength="10000" class="np-input !h-auto !py-3" @if ($internal) style="border-color:var(--warning)" @endif></textarea>{!! $err('reply') !!}
                    @include('livewire.support._files', ['prop' => 'replyFiles', 'list' => $replyFiles])
                    {!! $err('replyFiles') !!}@foreach ($errors->get('replyFiles.*') as $fe)<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $fe[0] ?? '' }}</p>@endforeach
                    <div class="flex flex-wrap items-center justify-end gap-3">
                        <label class="mr-auto flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="internal">{{ __('İç not olarak ekle') }}</label>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="send,replyFiles">{{ $internal ? __('Not ekle') : __('Yanıtla') }}</button>
                    </div>
                </form>
            </section>
            <aside class="flex flex-col gap-4">
                <section class="np-card hover:transform-none flex flex-col gap-3 !p-5 text-[13px]">
                    <div><div class="np-muted">{{ __('Hesap') }}</div><div class="font-mono font-semibold">{{ $t->account?->username }}</div><div class="font-mono np-muted">{{ $t->account?->domain }}</div></div>
                    @if ($t->domain)<div><div class="np-muted">{{ __('İlgili alan adı') }}</div><div class="font-mono">{{ $t->domain }}</div></div>@endif
                    <div class="flex flex-col gap-1.5"><label for="sa-st" class="np-muted">{{ __('Durum') }}</label>
                        <select id="sa-st" class="np-input !h-10 text-[13px]" wire:change="setStatus($event.target.value)">@foreach (['open', 'answered', 'closed'] as $s)<option value="{{ $s }}" @selected($t->status === $s)>{{ $label($s) }}</option>@endforeach</select></div>
                    <div class="flex flex-col gap-1.5"><label for="sa-p" class="np-muted">{{ __('Öncelik') }}</label>
                        <select id="sa-p" class="np-input !h-10 text-[13px]" wire:change="setPriority($event.target.value)">@foreach (T::PRIORITIES as $k => $v)<option value="{{ $k }}" @selected($t->priority === $k)>{{ __($v) }}</option>@endforeach</select></div>
                    <div class="flex flex-col gap-1.5"><label for="sa-a" class="np-muted">{{ __('Sorumlu') }}</label>
                        <select id="sa-a" class="np-input !h-10 text-[13px]" wire:change="assign($event.target.value)"><option value="0">{{ __('— atanmadı —') }}</option>@foreach ($admins as $u)<option value="{{ $u->id }}" @selected($t->assigned_to === $u->id)>{{ $u->name ?: $u->email }}</option>@endforeach</select></div>
                </section>
                @if ($others->isNotEmpty())
                    <section class="np-card hover:transform-none flex flex-col gap-2 !p-5 text-[13px]">
                        <div class="font-semibold">{{ __('Hesabın diğer talepleri') }}</div>
                        @foreach ($others as $o)
                            <button type="button" wire:click="open({{ $o->id }})" class="flex items-center gap-2 text-left"><span class="font-mono np-muted">{{ $o->number() }}</span><span class="min-w-0 flex-1 truncate">{{ $o->subject }}</span><span class="np-badge {{ $badge($o->status) }}">{{ $label($o->status) }}</span></button>
                        @endforeach
                    </section>
                @endif
            </aside>
        </div>
    @else
        <div class="flex flex-wrap items-center gap-2">
            @foreach (['open' => __('Yanıt bekleyen'), 'answered' => __('Müşteride'), 'closed' => \App\Support\Locale::c('Kapalı', 'talep'), 'all' => __('Tümü')] as $k => $v)
                <button type="button" wire:click="$set('filter', '{{ $k }}')" class="np-btn !h-9 !px-3 text-[13px] {{ $filter === $k ? 'np-btn-primary' : '' }}">{{ $v }}@if ($k !== 'all') ({{ $counts[$k] ?? 0 }})@endif</button>
            @endforeach
            <input type="search" wire:model.live.debounce.400ms="search" class="np-input !h-9 ml-auto sm:!w-[260px] text-[13px]" placeholder="{{ __('Konu, hesap, alan adı ya da #numara') }}" aria-label="{{ __('Taleplerde ara') }}">
        </div>
        <section class="np-card np-rise !p-0">
            @forelse ($list as $x)
                <button type="button" wire:key="ta-{{ $x->id }}" wire:click="open({{ $x->id }})" class="flex w-full flex-wrap items-center gap-3 border-b px-5 py-4 text-left last:border-b-0" style="border-color:var(--border)">
                    <span class="font-mono text-[12px] np-muted">{{ $x->number() }}</span>
                    <span class="min-w-0 flex-1"><span class="block truncate text-[15px] font-semibold">{{ $x->subject }}</span>
                        <span class="block text-[12px] np-muted"><span class="font-mono">{{ $x->account?->username }}</span> · {{ __(T::CATEGORIES[$x->category] ?? '') }}@if ($x->assignee) · {{ $x->assignee->name ?: $x->assignee->email }}@endif</span></span>
                    @if ($x->priority !== 'normal')<span class="np-badge {{ $prio($x->priority) }}">{{ __(T::PRIORITIES[$x->priority]) }}</span>@endif
                    <span class="np-badge {{ $badge($x->status) }}">{{ $label($x->status) }}</span>
                    <span class="text-[12px] np-muted">{{ $x->last_reply_at?->diffForHumans() }}</span>
                </button>
            @empty
                <div class="px-6 py-10 text-center text-[14px] np-muted">{{ $filter === 'open' ? __('Yanıt bekleyen talep yok.') : __('Talep yok.') }}</div>
            @endforelse
        </section>
    @endif
</div>
