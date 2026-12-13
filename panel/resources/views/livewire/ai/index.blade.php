@php
    use App\Ai\Tools;
    use App\Livewire\Ai\Index as Ai;
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $disabled = $disabled ?? false;
    $msgs = $conv?->messages ?? [];
    $pending = $conv?->pending;
    $stateBadge = fn ($s) => match ($s) {
        'done' => [__('Onaylandı, yapıldı'), 'var(--success-soft)', 'var(--success)'],
        'rejected' => [__('Reddedildi'), 'var(--surface-2)', 'inherit'],
        'failed' => [__('Onaylandı, başarısız'), 'var(--accent-soft)', 'var(--accent-text)'],
        default => [__('Onay bekliyor'), 'var(--warning-soft)', 'var(--warning)'],
    };
@endphp
<div class="flex flex-col gap-5" x-data="npChat" data-next="{{ $working ? '1' : '' }}">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Asistan') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ $customer
                ? __('Sitenle ilgili soruları sor: günlüklere, ayarlara ve durumuna kendisi bakar. Değişiklik önerirse senin onayınla yapar.')
                : __('Sunucuyla ilgili soruları sor: günlüklere, servislere ve ayarlara kendisi bakar. Değişiklikleri yalnızca senin onayınla yapar.') }}</p>
        </div>
        @unless ($disabled)
            <div class="flex flex-wrap items-center gap-2">
                @if ($configured)
                    <span class="np-badge" style="background:var(--surface-2)">{{ $providers[$current['provider']][0] ?? '' }} · <span class="font-mono">{{ $current['model'] }}</span></span>
                @endif
                <button type="button" wire:click="openSettings" class="np-btn inline-flex items-center gap-2"><x-icon name="cog" :size="16" />{{ __('Ayarlar') }}</button>
                <button type="button" wire:click="newChat" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="plus" :size="16" />{{ __('Yeni sohbet') }}</button>
            </div>
        @endunless
    </section>

    @if ($disabled)
        <section class="np-card np-rise !p-7">
            <h2 class="text-[17px] font-bold">{{ __('Asistan paketinde yok') }}</h2>
            <p class="mt-2 text-[14px] np-muted">{{ __('Yapay zekâ asistanını kullanmak için hizmet sağlayıcınla görüş.') }}</p>
        </section>
    @elseif (! $configured)
        <section class="np-card np-rise flex flex-col items-start gap-4 !p-7">
            <h2 class="text-[17px] font-bold">{{ __('Asistanı kendi anahtarınla bağla') }}</h2>
            <p class="max-w-[760px] text-[14px] leading-6 np-muted">{{ __('Asistan, seçtiğin yapay zekâ sağlayıcısını (Anthropic Claude, Google Gemini ya da OpenAI) kendi API anahtarınla kullanır; ücreti varsa sağlayıcıya sen ödersin, NonePanel ücret almaz. Anahtar sunucuda şifreli saklanır ve tarayıcıya geri gönderilmez.') }}</p>
            <ul class="list-disc pl-5 text-[13px] leading-6 np-muted">
                <li>{{ __('Sorduğun sorular ve asistanın baktığı bilgiler (günlük satırları, ayarlar, dosya içerikleri) seçtiğin sağlayıcıya gönderilir. Parola ve anahtar gibi gizli değerler gönderilmeden önce maskelenir.') }}</li>
                <li>{{ __('Değişiklik yapan her işlem (servisi yeniden başlatma, SSL alma, IP engeli kaldırma…) önce sana gösterilir; onaylamadan yapılmaz. Silme işlemleri asistana hiç açık değildir.') }}</li>
            </ul>
            <button type="button" wire:click="openSettings" class="np-btn np-btn-primary">{{ __('Anahtarı bağla') }}</button>
        </section>
    @else
        <div class="grid gap-5 lg:grid-cols-[260px_minmax(0,1fr)]">
            <aside class="np-card hover:transform-none hidden max-h-[72vh] flex-col gap-1 overflow-y-auto !p-3 lg:flex">
                <div class="px-2 pb-1 text-[12px] font-semibold np-muted">{{ __('Sohbetler') }}</div>
                @forelse ($list as $l)
                    <div wire:key="cl-{{ $l->id }}" class="group flex items-center gap-1 rounded-xl {{ $l->id === $cid ? '' : 'np-muted' }}" @if ($l->id === $cid) style="background:var(--surface-2)" @endif>
                        <button type="button" wire:click="open({{ $l->id }})" class="min-w-0 flex-1 truncate px-2.5 py-2 text-left text-[13px]" title="{{ $l->title }}">{{ $l->title !== '' ? $l->title : __('Yeni sohbet') }}</button>
                        <button type="button" wire:click="askDelete({{ $l->id }})" class="rounded-lg p-1.5 opacity-60 hover:opacity-100" aria-label="{{ __('Sohbeti sil') }}"><x-icon name="trash" :size="13" /></button>
                    </div>
                @empty
                    <p class="px-2.5 py-2 text-[13px] np-muted">{{ __('Henüz sohbet yok.') }}</p>
                @endforelse
                <p class="mt-auto px-2.5 pt-3 text-[11px] np-muted">{{ __('Sohbetler 90 gün saklanır.') }}</p>
            </aside>

            <section class="np-card hover:transform-none flex min-h-[60vh] min-w-0 flex-col !p-0">
                <div x-data x-np-scroll-end class="flex max-h-[62vh] min-h-[40vh] flex-1 flex-col gap-4 overflow-y-auto p-5 sm:p-6" aria-live="polite">
                    @if (! $conv)
                        <div class="m-auto flex max-w-[620px] flex-col items-center gap-4 text-center">
                            <span class="grid h-12 w-12 place-items-center rounded-2xl" style="background:var(--surface-2)"><x-icon name="sparkle" :size="22" /></span>
                            <p class="text-[15px] np-muted">{{ __('Ne öğrenmek ya da düzeltmek istiyorsun?') }}</p>
                            <div class="flex flex-wrap justify-center gap-2">
                                @foreach ($suggestions as $sg)
                                    <button type="button" wire:click="ask(@js($sg))" class="np-btn !py-1.5 text-[13px]">{{ $sg }}</button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @foreach ($msgs as $i => $m)
                        @if ($m['role'] === 'user')
                            <div wire:key="m{{ $i }}" class="ml-auto max-w-[85%] whitespace-pre-wrap break-words rounded-2xl rounded-br-md px-4 py-2.5 text-[14px]" style="background:var(--accent);color:var(--on-accent)">{{ $m['text'] }}</div>
                        @elseif ($m['role'] === 'assistant')
                            <div wire:key="m{{ $i }}" class="flex max-w-[92%] flex-col gap-2">
                                @if (($m['text'] ?? '') !== '')
                                    <div class="np-md break-words text-[14px] leading-6">{!! Ai::markdown($m['text']) !!}</div>
                                @endif
                                @php $reads = collect($m['calls'] ?? [])->reject(fn ($c) => ($tools[$c['name']]['write'] ?? false)); @endphp
                                @if ($reads->isNotEmpty())
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($reads as $c)
                                            <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[12px] np-muted" style="background:var(--surface-2)"><x-icon name="search" :size="12" />{{ Tools::label($c['name']) }}@if ($d = Tools::detail($c['args'] ?? [])) <span class="font-mono">· {{ $d }}</span>@endif</span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @elseif ($m['role'] === 'tool' && ! empty($m['decisions']))
                            <div wire:key="m{{ $i }}" class="flex max-w-[92%] flex-col gap-2">
                                @foreach ($m['decisions'] as $d)
                                    @php [$bl, $bb, $bf] = $stateBadge($d['state']); @endphp
                                    <div class="flex flex-wrap items-center gap-2 rounded-2xl border px-4 py-2.5 text-[13px]" style="border-color:var(--border)">
                                        <x-icon name="shield" :size="14" /><span class="min-w-0 flex-1">{{ $d['summary'] }}</span>
                                        <span class="np-badge" style="background:{{ $bb }};color:{{ $bf }}">{{ $bl }}</span>
                                        @if (! empty($d['error']))<span class="w-full text-[12px]" style="color:var(--accent-text)">{{ is_string($d['error']) ? $d['error'] : '' }}</span>@endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @endforeach

                    @if ($pending)
                        <div class="flex max-w-[92%] flex-col gap-2" wire:key="pending">
                            @foreach ($pending['calls'] as $p)
                                <div wire:key="p-{{ $p['id'] }}" class="flex flex-col gap-3 rounded-2xl border p-4" style="border-color:var(--warning);background:var(--warning-soft)">
                                    <div class="flex items-start gap-2.5">
                                        <span style="color:var(--warning)"><x-icon name="shield" :size="18" /></span>
                                        <div class="min-w-0 flex-1">
                                            <div class="text-[12px] font-semibold np-muted">{{ __('Asistan şu değişikliği yapmak istiyor') }}</div>
                                            <div class="mt-0.5 text-[14px] font-semibold">{{ $p['summary'] }}</div>
                                        </div>
                                    </div>
                                    @if ($p['state'] === 'wait')
                                        <div class="flex justify-end gap-2">
                                            <button type="button" wire:click="decide('{{ $p['id'] }}', false)" class="np-btn !py-1.5 text-[13px]">{{ __('Reddet') }}</button>
                                            <button type="button" wire:click="decide('{{ $p['id'] }}', true)" class="np-btn np-btn-primary !py-1.5 text-[13px]">{{ __('Onayla ve yap') }}</button>
                                        </div>
                                    @else
                                        @php [$bl, $bb, $bf] = $stateBadge($p['state']); @endphp
                                        <span class="np-badge self-end" style="background:{{ $bb }};color:{{ $bf }}">{{ $bl }}</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if ($working)
                        <div class="flex items-center gap-2 text-[13px] np-muted" role="status"><span class="np-dots" aria-hidden="true"><i></i><i></i><i></i></span>{{ __('Bakıyor…') }}
                            <button type="button" wire:click="stop" class="ml-2 underline">{{ __('Durdur') }}</button></div>
                    @endif
                    @if ($error)
                        <div class="flex items-start gap-2 rounded-2xl border px-4 py-3 text-[13px]" role="alert" style="border-color:var(--accent);color:var(--accent-text)"><x-icon name="alert" :size="16" /><span>{{ $error }}</span></div>
                    @endif
                </div>

                <form wire:submit="send" class="flex items-end gap-2 border-t p-3 sm:p-4" style="border-color:var(--border)">
                    <label for="ai-in" class="sr-only">{{ __('Mesaj') }}</label>
                    <textarea id="ai-in" wire:model="input" rows="1" maxlength="8000" x-on:keydown="key" x-on:input="grow" class="np-input !h-auto max-h-[220px] min-h-[50px] flex-1 resize-none !py-3" placeholder="{{ $pending ? __('Önce yukarıdaki işlemi onayla ya da reddet') : __('Bir şey sor… (Enter gönderir, Shift+Enter alt satır)') }}" @disabled($pending || $working)></textarea>
                    <button type="submit" class="np-btn np-btn-primary !px-3.5" aria-label="{{ __('Gönder') }}" @disabled($pending || $working)><x-icon name="send" :size="17" /></button>
                </form>
                @if ($conv && ($conv->tokens_in + $conv->tokens_out) > 0)
                    <div class="px-4 pb-3 text-right text-[11px] np-muted">{{ __(':i girdi + :o çıktı token', ['i' => number_format($conv->tokens_in), 'o' => number_format($conv->tokens_out)]) }}</div>
                @endif
            </section>
        </div>
    @endif

    @if ($modal === 'settings')
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[6vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-s">
            <form wire:submit="saveSettings" role="dialog" aria-modal="true" aria-labelledby="as-title" class="np-rise w-full max-w-[600px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="as-title" class="text-xl font-bold">{{ __('Asistan ayarları') }}</h2>
                <div class="mt-5 flex flex-col gap-4">
                    <div class="flex flex-col gap-1.5"><label for="as-p" class="text-[12px] font-semibold np-muted">{{ __('Sağlayıcı') }}</label>
                        <select id="as-p" wire:model.live="sProvider" class="np-input">
                            @foreach ($providers as $k => $p)<option value="{{ $k }}">{{ $p[0] }}</option>@endforeach
                        </select></div>
                    <div class="flex flex-col gap-1.5"><label for="as-k" class="text-[12px] font-semibold np-muted">{{ __('API anahtarı') }}</label>
                        <div class="flex gap-2"><input id="as-k" type="password" wire:model="sKey" class="np-input font-mono" autocomplete="off" spellcheck="false" placeholder="{{ $hasKey ? __('Kayıtlı — değiştirmek için yenisini yaz') : '' }}">
                            <button type="button" wire:click="loadModels" class="np-btn whitespace-nowrap">{{ __('Modelleri getir') }}</button></div>
                        <span class="text-[12px] np-muted">{{ __('Anahtarı buradan al:') }} <a href="{{ $providers[$sProvider][1] }}" target="_blank" rel="noopener noreferrer" class="underline">{{ parse_url($providers[$sProvider][1], PHP_URL_HOST) }}</a></span>
                        {!! $err('sKey') !!}</div>
                    <div class="flex flex-col gap-1.5"><label for="as-m" class="text-[12px] font-semibold np-muted">{{ __('Model') }}</label>
                        @if (count($models))
                            <select id="as-m" wire:model="sModel" class="np-input">
                                @foreach ($models as $m)<option value="{{ $m['id'] }}">{{ $m['name'] }}@if ($m['name'] !== $m['id']) ({{ $m['id'] }})@endif</option>@endforeach
                            </select>
                        @else
                            <p class="text-[13px] np-muted">{{ __('Anahtarı girip "Modelleri getir"e bas.') }}</p>
                        @endif
                        {!! $err('sModel') !!}</div>
                    @if (! $customer && $sProvider === 'openai')
                        <div class="flex flex-col gap-1.5"><label for="as-b" class="text-[12px] font-semibold np-muted">{{ __('API adresi (isteğe bağlı)') }}</label>
                            <input id="as-b" wire:model="sBase" class="np-input font-mono" placeholder="https://api.openai.com/v1" spellcheck="false">
                            <span class="text-[12px] np-muted">{{ __('OpenAI uyumlu başka bir servis (ör. OpenRouter) için. Boş bırakılırsa OpenAI.') }}</span>
                            {!! $err('sBase') !!}</div>
                    @endif
                    <label class="flex items-start gap-2.5 text-sm"><input type="checkbox" wire:model="sWrite" class="mt-1"><span>{{ __('Asistan değişiklik önerebilsin') }}<br><span class="text-[12px] np-muted">{{ __('Her değişiklik önce sana gösterilir, onaylamadan yapılmaz. Kapalıyken asistan yalnızca bakar ve anlatır.') }}</span></span></label>
                    @if ($sProvider === 'gemini')
                        <p class="rounded-2xl p-3 text-[12px] leading-5" style="background:var(--warning-soft)">{{ __('Ücretsiz katmandaki Gemini anahtarlarında Google, gönderilen içeriği ürünlerini geliştirmek için kullanabilir. Sunucu bilgilerin için faturalandırması açık bir anahtar kullanman önerilir.') }}</p>
                    @endif
                    <p class="text-[12px] leading-5 np-muted">{{ __('Sorular ve asistanın baktığı bilgiler bu sağlayıcıya gönderilir; gizli değerler maskelenir. Anahtar sunucuda şifreli saklanır.') }}</p>
                </div>
                <div class="mt-6 flex flex-wrap justify-end gap-2">
                    @if ($hasKey)<button type="button" wire:click="removeSettings" class="np-btn mr-auto">{{ __('Anahtarı sil') }}</button>@endif
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="saveSettings">{{ __('Kaydet') }}</button>
                </div>
            </form>
        </div>
    @elseif ($modal === 'delete')
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-d">
            <div role="dialog" aria-modal="true" aria-labelledby="ad-title" class="np-rise w-full max-w-[440px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="ad-title" class="text-xl font-bold">{{ __('Sohbet silinsin mi?') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Sohbet kalıcı olarak silinir. Asistanın yaptığı işlemler işlem kayıtlarında kalır.') }}</p>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="doDelete" class="np-btn np-btn-primary">{{ __('Sil') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
