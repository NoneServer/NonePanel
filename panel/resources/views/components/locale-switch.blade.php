@props(['size' => 46])
{{-- Dil seçici: sunucuya POST eder (girişliyse kullanıcıya kaydedilir), sayfa aynı yerde yeniden açılır --}}
<div class="relative" x-data="{ o: false }" x-on:click.outside="o = false" x-on:keydown.escape="o = false">
    <button type="button" x-on:click="o = !o" class="grid place-items-center rounded-[14px] border font-mono text-[13px] font-bold"
        style="width:{{ $size }}px;height:{{ $size }}px;background:var(--surface);border-color:var(--border)" x-bind:aria-expanded="o" aria-haspopup="true" aria-label="{{ __('Dil') }}: {{ \App\Support\Locale::SUPPORTED[app()->getLocale()] }}" title="{{ __('Dil') }}">
        {{ strtoupper(app()->getLocale()) }}
    </button>
    <form x-show="o" x-cloak x-transition.opacity method="POST" action="{{ \App\Support\Panel::isUser() ? route('u.locale.set') : route('locale.set') }}" class="absolute right-0 top-[calc(100%+6px)] z-50 flex min-w-[150px] flex-col rounded-xl border p-1.5" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-float)">
        @csrf
        <input type="hidden" name="to" value="{{ request()->getRequestUri() }}">
        @foreach (\App\Support\Locale::SUPPORTED as $code => $name)
            <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm" style="{{ app()->getLocale() === $code ? 'background:var(--surface-2);font-weight:700' : '' }}">
                <span class="w-6 font-mono text-[12px] np-muted">{{ strtoupper($code) }}</span>{{ $name }}
            </button>
        @endforeach
    </form>
</div>
