{{-- Menü (config/menu.php). Sidebar'da ve mobil "Diğer" panelinde kullanılır; dıştaki x-data "open" durumunu sağlar. --}}
<nav class="np-nav flex flex-col gap-0.5" aria-label="{{ __('Ana menü') }}">
    @foreach ($menu ?? config('menu') as $item)
        @if (! empty($item['children']))
            <div data-np-group="{{ $item['key'] }}" data-np-label="{{ __($item['label']) }}" class="flex flex-col">
            <button type="button" x-on:click="open = open === '{{ $item['key'] }}' ? null : '{{ $item['key'] }}'"
                x-bind:class="open === '{{ $item['key'] }}' && 'is-open'" x-bind:aria-expanded="open === '{{ $item['key'] }}'">
                <x-icon :name="$item['icon']" /><span class="flex-1">{{ __($item['label']) }}</span>
                @if ($item['key'] === 'billing' && auth()->guard('web')->check() && ($gb = \App\Services\Billing::attentionCount()))<span data-np-badge class="rounded-full px-2 py-0.5 text-[11px] font-bold" style="background:var(--accent);color:var(--on-accent)">{{ $gb }}</span>@endif
                <x-icon name="chevron" :size="16" class="transition-transform duration-200" x-bind:class="open === '{{ $item['key'] }}' && 'rotate-90'" />
            </button>
            <div class="np-sub flex flex-col" x-show="open === '{{ $item['key'] }}' || hits.{{ $item['key'] }}" x-collapse x-cloak>
                @foreach ($item['children'] as $child)
                    @if (is_array($child) && isset($child['route']))
                        @php $cb = ($child['route'] === 'billing.orders' && auth()->guard('web')->check()) ? \App\Services\Billing::attentionCount() : null; @endphp
                        <a data-np-item="{{ __($child['label']) }}" href="{{ route($child['route']) }}" wire:navigate @class(['is-active' => request()->routeIs($child['route']), 'flex items-center gap-2' => $cb])>@if ($cb)<span class="flex-1">{{ __($child['label']) }}</span><span data-np-badge class="rounded-full px-2 py-0.5 text-[11px] font-bold" style="background:var(--accent);color:var(--on-accent)">{{ $cb }}</span>@else{{ __($child['label']) }}@endif</a>
                    @else
                        <span data-np-item="{{ __(is_array($child) ? $child['label'] : $child) }}" class="np-soon flex cursor-default items-center gap-2 np-muted" aria-disabled="true" title="{{ __('Bu bölüm henüz hazır değil') }}"><span class="min-w-0 flex-1">{{ __(is_array($child) ? $child['label'] : $child) }}</span><span class="flex-none" aria-label="{{ __('yakında') }}"><x-icon name="clock" :size="14" /></span></span>
                    @endif
                @endforeach
            </div>
            </div>
        @else
            @php $active = isset($item['route']) && request()->routeIs($item['route'], ...($item['also'] ?? [])); @endphp
            @php $badge = match ($item['key']) {
                'updates' => \Illuminate\Support\Facades\Cache::get('np.updates.total'),
                'vendor-support' => auth()->guard('web')->check() ? \App\Models\VendorTicket::where('unread', true)->count() : null, // NonePanel ekibinden yeni yanıt (#145)
                'support' => auth()->guard('web')->check() ? \App\Services\Support::openCount() : null, // yanıt bekleyen talepler
                'u-support' => auth('customer')->check() ? (\App\Support\Panel::isCustomerPool() ? (int) (\App\Services\Broker::me()['support_unread'] ?? 0) : \App\Models\SupportTicket::where('account_id', auth('customer')->id())->unreadByCustomer()->count()) : null, // müşteriye yeni yanıt (müşteri sürecinde aracıdan, karar #158)
                default => null,
            }; @endphp
            @if (isset($item['route']))
                <a data-np-item="{{ __($item['label']) }}" href="{{ route($item['route']) }}" @class(['is-active' => $active]) wire:navigate>
                    <x-icon :name="$item['icon']" /><span class="flex-1">{{ __($item['label']) }}</span>
                    @if ($badge)<span data-np-badge class="rounded-full px-2 py-0.5 text-[11px] font-bold" style="background:var(--accent);color:var(--on-accent)">{{ $badge }}</span>@endif
                </a>
            @else
                <span data-np-item="{{ __($item['label']) }}" class="np-soon flex cursor-default items-center np-muted" aria-disabled="true" title="{{ __('Bu bölüm henüz hazır değil') }}">
                    <x-icon :name="$item['icon']" /><span class="min-w-0 flex-1">{{ __($item['label']) }}</span>
                    <span class="flex-none" aria-label="{{ __('yakında') }}"><x-icon name="clock" :size="15" /></span>
                </span>
            @endif
        @endif
    @endforeach
</nav>
