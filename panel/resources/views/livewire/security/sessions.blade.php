@php
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $ago = fn ($ts) => \Illuminate\Support\Carbon::createFromTimestamp($ts)->diffForHumans();
    $fmt = fn ($t) => \Illuminate\Support\Carbon::parse($t)->timezone(config('app.timezone'))->translatedFormat('j M Y H:i');
    $tabs = ['yonetici' => __('Yönetici oturumları'), 'musteri' => __('Müşteri oturumları'), 'gecmis' => __('Giriş geçmişi')];
    $results = ['ok' => __('Başarılı'), 'failed' => __('Hatalı parola'), '2fa_failed' => __('Hatalı doğrulama kodu')];
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Panel oturumları') }}</h1>
        <p class="mt-1.5 max-w-[800px] text-[15px] np-muted">{{ __('Panele kimlerin, hangi cihazlardan girdiği. Tanımadığın bir oturumu kapat ve parolayı değiştir. Daha önce kullanılmamış bir cihazdan giriş yapılınca giriş yapan kişiye e-posta gider.') }}</p>
    </section>

    <div class="flex flex-wrap gap-2" role="tablist">
        @foreach ($tabs as $k => $l)
            <button type="button" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $k }}')" class="np-btn !py-2 text-[13px] {{ $tab === $k ? 'np-btn-primary' : '' }}">{{ $l }}</button>
        @endforeach
    </div>

    @if ($tab === 'yonetici')
        <section class="flex flex-col gap-2.5">
            <div class="flex justify-end"><button type="button" wire:click="ask('others')" class="np-btn !py-2 text-[13px]">{{ __('Diğer oturumlarımı kapat') }}</button></div>
            @foreach ($rows as $r)
                <article wire:key="r-{{ $r['id'] }}" class="np-card flex flex-wrap items-center gap-4 !p-4">
                    <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="users" :size="18" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2"><span class="font-semibold">{{ $r['who'] }}</span>
                            @if ($r['current'])<span class="np-badge" style="background:var(--success-soft);color:var(--success)">{{ __('bu oturum') }}</span>@endif</div>
                        <div class="mt-0.5 text-[13px] np-muted" title="{{ $r['ua'] }}">{{ $r['device'] }} · <span class="font-mono">{{ $r['ip'] }}</span> · {{ __('son etkinlik :t', ['t' => $ago($r['last'])]) }}</div>
                    </div>
                    @unless ($r['current'])<button type="button" wire:click="ask('root', '{{ $r['id'] }}', @js($r['who']))" class="np-btn !py-2 text-[13px]">{{ \App\Support\Locale::c('Kapat', 'oturum') }}</button>@endunless
                </article>
            @endforeach
        </section>
    @elseif ($tab === 'musteri')
        <section class="flex flex-col gap-2.5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="notifyCustomer">{{ __('Müşteriye yeni cihazdan girişi e-postayla bildir (hesapta e-posta varsa)') }}</label>
                @if (count($rows))<button type="button" wire:click="ask('user_all')" class="np-btn !py-2 text-[13px]">{{ __('Tüm müşteri oturumlarını kapat') }}</button>@endif
            </div>
            @forelse ($rows as $r)
                <article wire:key="u-{{ $r['id'] }}" class="np-card flex flex-wrap items-center gap-4 !p-4">
                    <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="globe" :size="18" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2"><span class="font-semibold">{{ $r['who'] }}</span><span class="text-[13px] np-muted">{{ $r['domain'] }}</span>
                            @if ($r['admin'])<span class="np-badge" style="background:var(--surface-2)">{{ __('yönetici görüntülemesi') }}</span>@endif</div>
                        <div class="mt-0.5 text-[13px] np-muted" title="{{ $r['ua'] }}">{{ $r['device'] }} · <span class="font-mono">{{ $r['ip'] }}</span> · {{ __('son etkinlik :t', ['t' => $ago($r['last'])]) }}</div>
                    </div>
                    <button type="button" wire:click="ask('user', '{{ $r['id'] }}', @js($r['who']))" class="np-btn !py-2 text-[13px]">{{ \App\Support\Locale::c('Kapat', 'oturum') }}</button>
                </article>
            @empty
                <p class="text-sm np-muted">{{ __('Şu anda açık müşteri oturumu yok.') }}</p>
            @endforelse
        </section>
    @else
        <section class="flex flex-col gap-3">
            <div class="flex flex-wrap gap-2">
                <select wire:model.live="result" class="np-input !py-1.5 text-[13px]" aria-label="{{ __('Sonuç') }}">
                    <option value="">{{ __('Tüm girişler') }}</option>
                    @foreach ($results as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    <option value="new">{{ __('Yeni cihazdan') }}</option>
                </select>
            </div>
            <div class="np-card overflow-x-auto !p-0">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-[12px] np-muted"><th class="px-5 py-3 font-semibold">{{ __('Zaman') }}</th><th class="px-3 py-3 font-semibold">{{ __('Panel') }}</th><th class="px-3 py-3 font-semibold">{{ __('Kim') }}</th><th class="px-3 py-3 font-semibold">{{ __('Sonuç') }}</th><th class="px-3 py-3 font-semibold">{{ __('IP') }}</th><th class="px-5 py-3 font-semibold">{{ __('Cihaz') }}</th></tr></thead>
                    <tbody>
                        @forelse ($events as $e)
                            <tr wire:key="e-{{ $e['id'] }}" class="border-t" style="border-color:var(--border)">
                                <td class="whitespace-nowrap px-5 py-2.5">{{ $fmt($e['created_at']) }}</td>
                                <td class="px-3 py-2.5">{{ $e['panel'] === 'root' ? __('Yönetici') : __('Müşteri') }}</td>
                                <td class="px-3 py-2.5 font-mono text-[12px]">{{ $e['name'] ?: '—' }}</td>
                                <td class="px-3 py-2.5">
                                    <span class="np-badge" style="{{ $e['result'] === 'ok' ? 'background:var(--success-soft);color:var(--success)' : 'background:var(--accent-soft);color:var(--accent-text)' }}">{{ $results[$e['result']] ?? $e['result'] }}</span>
                                    @if ($e['new_device'])<span class="np-badge" style="background:var(--surface-2)">{{ __('yeni cihaz') }}</span>@endif
                                </td>
                                <td class="px-3 py-2.5 font-mono text-[12px]">{{ $e['ip'] }}</td>
                                <td class="px-5 py-2.5 text-[13px] np-muted" title="{{ $e['user_agent'] }}">{{ $e['device'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-5 py-10 text-center np-muted">{{ __('Kayıt yok') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="text-[12px] np-muted">{{ __('Kayıtlar 90 gün saklanır. Hatalı denemeler ayrıca otomatik engellemeye sayılır.') }}</p>
        </section>
    @endif

    @if ($confirm)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('confirm', null)" wire:key="m-s">
            <div role="dialog" aria-modal="true" aria-labelledby="s-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="s-title" class="text-xl font-bold">{{ ['root' => __('Oturumu kapat'), 'user' => __('Oturumu kapat'), 'others' => __('Diğer oturumlarımı kapat'), 'user_all' => __('Tüm müşteri oturumlarını kapat')][$confirm['kind']] ?? '' }}</h2>
                <p class="mt-2 text-sm np-muted">{{ [
                    'root' => __(':u kullanıcısının bu oturumu kapanır; "beni hatırla" ile hatırlanan cihazları da yeniden giriş ister.', ['u' => $confirm['label']]),
                    'user' => __(':u hesabının bu oturumu kapanır; yeniden giriş yapması gerekir.', ['u' => $confirm['label']]),
                    'others' => __('Bu tarayıcı dışındaki tüm oturumların kapanır; hatırlanan cihazların da yeniden giriş ister.'),
                    'user_all' => __('Açık olan tüm müşteri oturumları kapanır; müşteriler yeniden giriş yapar.'),
                ][$confirm['kind']] ?? '' }}</p>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('confirm', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="doConfirm" class="np-btn np-btn-primary">{{ \App\Support\Locale::c('Kapat', 'oturum') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
