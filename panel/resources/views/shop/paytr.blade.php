<x-layouts.shop :title="__('Ödeme')">
    <h1 class="text-[24px] font-bold">{{ __('Sipariş :n · ödeme', ['n' => $o->number]) }}</h1>
    <p class="mt-1 text-[13px] np-muted">{{ __('Kart bilgilerin PayTR\'nin güvenli sayfasında alınır; bu panel kart bilgisi görmez.') }}</p>
    <iframe src="{{ $src }}" title="PayTR" class="mt-5 w-full rounded-2xl border" style="height:760px;border-color:var(--border);background:#fff" allow="payment" referrerpolicy="no-referrer"></iframe>
    <p class="mt-3 text-[13px]"><a href="{{ \App\Services\Billing::orderUrl($o) }}" class="underline">{{ __('Sipariş sayfasına dön') }}</a></p>
</x-layouts.shop>
