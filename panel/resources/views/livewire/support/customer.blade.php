@php
    use App\Models\SupportTicket as T;
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $badge = fn ($s) => match ($s) { 'open' => 'np-badge-warn', 'answered' => 'np-badge-ok', default => 'np-badge-off' };
    $label = fn ($s) => match ($s) { 'open' => __('Yanıt bekleniyor'), 'answered' => __('Yanıtlandı'), default => \App\Support\Locale::c('Kapalı', 'talep') };
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Destek') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('Hizmet sağlayıcına sorunu ya da isteğini yaz; yanıt burada görünür ve e-postayla da bildirilir.') }}</p>
        </div>
        @unless ($creating)
            <button type="button" wire:click="startNew" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="plus" :size="16" />{{ __('Yeni talep') }}</button>
        @endunless
    </section>

    @if ($creating)
        <form wire:submit="create" class="np-card np-rise flex flex-col gap-4 !p-6">
            <h2 class="text-[17px] font-bold">{{ __('Yeni destek talebi') }}</h2>
            <div class="flex flex-col gap-1.5"><label for="st-s" class="text-[12px] font-semibold np-muted">{{ __('Konu') }}</label>
                <input id="st-s" wire:model="subject" class="np-input" maxlength="150" placeholder="{{ __('ör. Sitem 500 hatası veriyor') }}">{!! $err('subject') !!}</div>
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="flex flex-col gap-1.5"><label for="st-c" class="text-[12px] font-semibold np-muted">{{ __('Kategori') }}</label>
                    <select id="st-c" wire:model="category" class="np-input">@foreach (T::CATEGORIES as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
                <div class="flex flex-col gap-1.5"><label for="st-p" class="text-[12px] font-semibold np-muted">{{ __('Öncelik') }}</label>
                    <select id="st-p" wire:model="priority" class="np-input">@foreach (T::PRIORITIES as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
                <div class="flex flex-col gap-1.5"><label for="st-d" class="text-[12px] font-semibold np-muted">{{ __('İlgili alan adı') }}</label>
                    <select id="st-d" wire:model="domain" class="np-input"><option value="">{{ __('— genel —') }}</option>@foreach ($domains as $d)<option value="{{ $d }}">{{ $d }}</option>@endforeach</select></div>
            </div>
            <div class="flex flex-col gap-1.5"><label for="st-b" class="text-[12px] font-semibold np-muted">{{ __('Mesaj') }}</label>
                <textarea id="st-b" wire:model="body" rows="7" maxlength="10000" class="np-input !h-auto !py-3" placeholder="{{ __('Ne oldu, ne zamandan beri, hangi adreste? Hata mesajı varsa aynen yaz.') }}"></textarea>{!! $err('body') !!}</div>
            @include('livewire.support._files', ['prop' => 'files', 'list' => $files])
            {!! $err('files') !!}@foreach ($errors->get('files.*') as $fe)<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $fe[0] ?? '' }}</p>@endforeach
            <p class="text-[12px] np-muted">{{ __('Parola ya da kart bilgisi yazma; destek ekibi bunları asla istemez.') }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" wire:click="back" class="np-btn">{{ __('Vazgeç') }}</button>
                <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="create,files">{{ __('Gönder') }}</button>
            </div>
        </form>
    @elseif ($t)
        <section class="np-card np-rise flex flex-col gap-5 !p-6">
            <div class="flex flex-wrap items-start gap-3">
                <button type="button" wire:click="back" class="np-btn !h-9 !px-3 text-[13px]" aria-label="{{ __('Taleplere dön') }}">←</button>
                <div class="min-w-0 flex-1">
                    <h2 class="text-[18px] font-bold">{{ $t->subject }}</h2>
                    <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-[13px] np-muted">
                        <span class="font-mono">{{ $t->number() }}</span><span>{{ __(T::CATEGORIES[$t->category] ?? '') }}</span><span>{{ __('Öncelik: :p', ['p' => __(T::PRIORITIES[$t->priority] ?? '')]) }}</span>
                        @if ($t->domain)<span class="font-mono">{{ $t->domain }}</span>@endif
                        <span>{{ $t->created_at->translatedFormat('j F Y H:i') }}</span>
                    </div>
                </div>
                <span class="np-badge {{ $badge($t->status) }}">{{ $label($t->status) }}</span>
            </div>
            @include('livewire.support._thread', ['admin' => false])
            <form wire:submit="send" class="flex flex-col gap-3 border-t pt-4" style="border-color:var(--border)">
                <label for="st-r" class="text-[12px] font-semibold np-muted">{{ $t->status === 'closed' ? __('Yazarsan talep yeniden açılır') : __('Yanıtın') }}</label>
                <textarea id="st-r" wire:model="reply" rows="4" maxlength="10000" class="np-input !h-auto !py-3"></textarea>{!! $err('reply') !!}
                @include('livewire.support._files', ['prop' => 'replyFiles', 'list' => $replyFiles])
                {!! $err('replyFiles') !!}@foreach ($errors->get('replyFiles.*') as $fe)<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $fe[0] ?? '' }}</p>@endforeach
                <div class="flex flex-wrap justify-end gap-2">
                    @if ($t->status !== 'closed')<button type="button" wire:click="close" class="np-btn mr-auto">{{ __('Sorun çözüldü, kapat') }}</button>@endif
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="send,replyFiles">{{ __('Gönder') }}</button>
                </div>
            </form>
        </section>
    @else
        <div class="flex flex-wrap gap-2">
            @foreach (['active' => __('Süren (:n)', ['n' => $counts['active']]), 'closed' => __('Kapalı (:n)', ['n' => $counts['closed']]), 'all' => __('Tümü')] as $k => $v)
                <button type="button" wire:click="$set('filter', '{{ $k }}')" class="np-btn !h-9 !px-3 text-[13px] {{ $filter === $k ? 'np-btn-primary' : '' }}">{{ $v }}</button>
            @endforeach
        </div>
        <section class="np-card np-rise !p-0">
            @forelse ($list as $x)
                <button type="button" wire:key="tk-{{ $x->id }}" wire:click="open({{ $x->id }})" class="flex w-full flex-wrap items-center gap-3 border-b px-5 py-4 text-left last:border-b-0" style="border-color:var(--border)">
                    <span class="font-mono text-[12px] np-muted">{{ $x->number() }}</span>
                    <span class="min-w-0 flex-1 truncate text-[15px] font-semibold">{{ $x->subject }}</span>
                    @if ($x->status === 'answered')<span class="h-2 w-2 rounded-full" style="background:var(--success)" title="{{ __('Yeni yanıt') }}"></span>@endif
                    <span class="np-badge {{ $badge($x->status) }}">{{ $label($x->status) }}</span>
                    <span class="w-full text-[12px] np-muted sm:w-auto">{{ $x->last_reply_at?->diffForHumans() }}</span>
                </button>
            @empty
                <div class="px-6 py-10 text-center text-[14px] np-muted">{{ $filter === 'closed' ? __('Kapalı talep yok.') : __('Henüz destek talebin yok. Bir sorun olursa "Yeni talep" ile yaz.') }}</div>
            @endforelse
        </section>
    @endif
</div>
