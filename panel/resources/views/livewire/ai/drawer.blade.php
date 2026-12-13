{{-- Her sayfadaki asistan paneli (#114). Layout'ta @persist içinde: sayfa değişince açık kalır. --}}
@php
    $msgs = $conv?->messages ?? [];
    $pending = $conv?->pending;
    $fullUrl = $customer ? route('u.ai', $conv ? ['sohbet' => $conv->id] : []) : route('ai.index', $conv ? ['sohbet' => $conv->id] : []);
@endphp
<div x-data="npChat" data-next="{{ $working ? '1' : '' }}" x-on:keydown.escape.window="close">
    <button type="button" x-on:click="toggle" x-show="!open" class="fixed bottom-24 right-5 z-40 grid h-14 w-14 place-items-center rounded-full shadow-lg transition active:scale-95 lg:bottom-6"
        style="background:var(--accent);color:var(--on-accent);box-shadow:var(--shadow-modal)" aria-label="{{ __('Asistanı aç') }}" title="{{ __('Asistan') }}">
        <x-icon name="sparkle" :size="24" />
        @if ($pending)<span class="absolute -right-0.5 -top-0.5 h-3.5 w-3.5 rounded-full border-2" style="background:var(--warning);border-color:var(--bg)"></span>@endif
    </button>

    <aside x-show="open" x-cloak x-transition.opacity.duration.150ms class="fixed inset-y-0 right-0 z-50 flex w-full flex-col border-l sm:w-[460px]"
        style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" role="dialog" aria-label="{{ __('Asistan') }}">
        <header class="flex items-center gap-2 border-b px-4 py-3" style="border-color:var(--border)">
            <span style="color:var(--accent)"><x-icon name="sparkle" :size="18" /></span>
            <div class="min-w-0 flex-1">
                <div class="text-[15px] font-bold">{{ __('Asistan') }}</div>
                @if ($configured)<div class="truncate font-mono text-[11px] np-muted">{{ $current['model'] }}</div>@endif
            </div>
            @if ($configured && ! ($disabled ?? false))
                <button type="button" wire:click="newChat" class="np-btn !h-9 !px-2.5" title="{{ __('Yeni sohbet') }}" aria-label="{{ __('Yeni sohbet') }}"><x-icon name="plus" :size="16" /></button>
                <a href="{{ $fullUrl }}" wire:navigate class="np-btn !h-9 !px-2.5 inline-flex items-center" title="{{ __('Tam sayfada aç') }}" aria-label="{{ __('Tam sayfada aç') }}"><x-icon name="external" :size="16" /></a>
            @endif
            <button type="button" x-on:click="close" class="np-btn !h-9 !px-2.5" aria-label="{{ __('Kapat') }}"><x-icon name="x" :size="16" /></button>
        </header>

        @if ($disabled ?? false)
            <div class="p-5 text-[14px] np-muted">{{ __('Yapay zekâ asistanını kullanmak için hizmet sağlayıcınla görüş.') }}</div>
        @elseif (! $configured)
            <div class="flex flex-col items-start gap-3 p-5">
                <p class="text-[14px] np-muted">{{ __('Asistanı kullanmak için önce kendi yapay zekâ anahtarını bağla (Claude, Gemini ya da OpenAI).') }}</p>
                <a href="{{ $customer ? route('u.ai') : route('ai.index') }}" wire:navigate class="np-btn np-btn-primary inline-flex items-center">{{ __('Anahtarı bağla') }}</a>
            </div>
        @else
            <div x-data x-np-scroll-end class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4" aria-live="polite">
                @if (! $conv)
                    <div class="m-auto flex flex-col items-stretch gap-2 text-center">
                        <p class="mb-1 text-[14px] np-muted">{{ __('Bu sayfayla ya da sunucuyla ilgili ne sormak istersin?') }}</p>
                        @foreach (array_merge([__('Bu sayfa ne işe yarıyor, nasıl kullanırım?')], array_slice($suggestions, 0, 3)) as $sg)
                            <button type="button" wire:click="ask(@js($sg))" class="np-btn !h-auto !py-2 text-left text-[13px]">{{ $sg }}</button>
                        @endforeach
                    </div>
                @endif
                @include('livewire.ai._messages')
            </div>
            <form wire:submit="send" class="flex items-end gap-2 border-t p-3" style="border-color:var(--border)">
                <label for="aid-in" class="sr-only">{{ __('Mesaj') }}</label>
                <textarea id="aid-in" wire:model="input" rows="1" maxlength="8000" x-on:keydown="key" x-on:input="grow" class="np-input !h-auto max-h-[180px] min-h-[46px] flex-1 resize-none !py-2.5 text-[14px]" placeholder="{{ $pending ? __('Önce yukarıdaki işlemi onayla ya da reddet') : __('Bir şey sor…') }}" @disabled($pending || $working)></textarea>
                <button type="submit" class="np-btn np-btn-primary !px-3" aria-label="{{ __('Gönder') }}" @disabled($pending || $working)><x-icon name="send" :size="16" /></button>
            </form>
        @endif
    </aside>
</div>
