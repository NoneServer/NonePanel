@php
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $hosts = collect($rows)->flatMap(fn ($a) => collect($a['domains'])->map(fn ($d) => ['name' => $d['name'], 'username' => $a['username']]));
    $site = $this->site();
    $kinds = [
        'php_setting' => [__('PHP ayarı'), __('php_value / php_flag bu sunucuda .htaccess ile çalışmaz (500 hatası). Düzeltince satır yoruma alınır, ayar aynı klasördeki .user.ini dosyasına taşınır.')],
        'php_handler' => [__('PHP işleyicisi'), __('Başka panelden kalan PHP sürüm satırı (AddHandler, suPHP). Burada PHP sürümünü panel belirler; düzeltince satır yoruma alınır.')],
        'unsupported' => [__('Desteklenmiyor'), __('Bu yönerge bu modda kullanılamaz (500 hatası). Kendiliğinden değiştirilmez; dosyayı elle düzenle.')],
    ];
    $tplPicked = collect($info['templates'] ?? [])->firstWhere('key', $tpl);
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Apache modu') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('.htaccess dosyasına ihtiyaç duyan siteler (WordPress eklentileri, OpenCart, PrestaShop, başka panelden taşınan siteler) için. Site nginx\'in arkasında, hesabın kendi Apache sürecinde çalışır; SSL, güvenlik duvarı ve engeller aynen geçerli kalır.') }}</p>
        </div>
        @if ($hosts->count())
            <select wire:model.live="host" class="np-input sm:!w-auto sm:min-w-[300px]" aria-label="{{ __('Alan adı') }}">
                @if ($customer)
                    @foreach ($hosts as $h)<option value="{{ $h['name'] }}">{{ $h['name'] }}</option>@endforeach
                @else
                    @foreach ($hosts->groupBy('username') as $u => $hs)<optgroup label="{{ $u }}">@foreach ($hs as $h)<option value="{{ $h['name'] }}">{{ $h['name'] }}</option>@endforeach</optgroup>@endforeach
                @endif
            </select>
        @endif
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if ($info && $site)
        @unless ($info['installed'])
            <div class="np-card flex flex-wrap items-center gap-3" role="note">
                <span style="color:var(--warning)"><x-icon name="alert" :size="22" /></span>
                <div class="min-w-0 flex-1 text-sm">{{ $customer ? __('Apache modu bu sunucuda kurulu değil; hizmet sağlayıcınla görüş.') : __('Apache bileşeni kurulu değil. Servisler → Bileşenler sayfasından kurabilirsin (birkaç dakika sürer).') }}</div>
                @unless ($customer)<a href="{{ route('services.components') }}" wire:navigate class="np-btn">{{ __('Bileşenler') }}</a>@endunless
            </div>
        @endunless

        <section class="np-card np-rise flex flex-wrap items-center gap-4 !p-6">
            <span class="grid h-11 w-11 place-items-center rounded-2xl" style="background:{{ $site['on'] ? 'var(--success-soft)' : 'var(--surface-2)' }};color:{{ $site['on'] ? 'var(--success)' : 'inherit' }}"><x-icon name="{{ $site['on'] ? 'check' : 'globe' }}" :size="20" /></span>
            <div class="min-w-[200px] flex-1">
                <div class="text-[16px] font-bold">{{ $site['on'] ? __('Apache arkasında') : __('Doğrudan nginx') }}</div>
                <div class="mt-0.5 text-[13px] np-muted">{{ $site['on']
                    ? __('.htaccess kuralları geçerli. Kök klasör: :r', ['r' => '~/'.$site['root']])
                    : __('.htaccess dosyaları yok sayılır (nginx bunları okumaz). Kök klasör: :r', ['r' => '~/'.$site['root']]) }}</div>
            </div>
            @if ($site['on'])
                <button type="button" wire:click="ask('off')" class="np-btn">{{ __('nginx\'e döndür') }}</button>
            @else
                <button type="button" wire:click="ask('on')" class="np-btn np-btn-primary" @disabled(! $info['installed'])>{{ __('Apache\'ye al') }}</button>
            @endif
        </section>

        <section class="np-card np-rise flex flex-col gap-4 !p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="text-[16px] font-bold">{{ __('.htaccess denetimi') }}</h2>
                    <p class="mt-0.5 text-[13px] np-muted">{{ __('Sitenin tüm .htaccess dosyalarında bu sunucuda 500 hatası verecek satırları bulur. Apache\'ye almadan önce de çalıştırabilirsin.') }}</p></div>
                <div class="flex gap-2">
                    <button type="button" wire:click="runScan" class="np-btn inline-flex items-center gap-2" wire:loading.attr="disabled" wire:target="runScan"><x-icon name="search" :size="16" />{{ __('Tara') }}</button>
                    @if ($scan && collect($scan['issues'])->where('kind', '!=', 'unsupported')->count())
                        <button type="button" wire:click="ask('fix')" class="np-btn np-btn-primary">{{ __('Düzelt') }}</button>
                    @endif
                </div>
            </div>
            @if ($scan)
                <p class="text-[13px] np-muted">{{ trans_choice(':n .htaccess dosyası incelendi.|:n .htaccess dosyası incelendi.', $scan['files'], ['n' => $scan['files']]) }}@if ($scan['more']) {{ __('Dosya sayısı sınırı aşıldı; yalnızca ilk dosyalar incelendi.') }}@endif</p>
                @forelse ($scan['issues'] as $i => $is)
                    <article wire:key="is-{{ $i }}" class="flex flex-col gap-1.5 rounded-2xl border p-4" style="border-color:var(--border)">
                        <div class="flex flex-wrap items-center gap-2 text-[13px]">
                            <span class="np-badge" style="background:{{ $is['kind'] === 'unsupported' ? 'var(--accent-soft)' : 'var(--warning-soft)' }}">{{ $kinds[$is['kind']][0] ?? $is['kind'] }}</span>
                            <span class="font-mono np-muted">~/{{ $is['file'] }}:{{ $is['line'] }}</span>
                        </div>
                        <code class="break-all font-mono text-[13px]">{{ $is['text'] }}</code>
                        <p class="text-[12px] np-muted">{{ $kinds[$is['kind']][1] ?? '' }}</p>
                    </article>
                @empty
                    <div class="flex items-center gap-2 rounded-xl p-3 text-[13px]" style="background:var(--success-soft)"><x-icon name="check" :size="16" />{{ __('Sorunlu satır yok.') }}</div>
                @endforelse
                @if (count($scan['skipped']))
                    <p class="text-[12px] np-muted">{{ __('İncelenemeyen (çok büyük ya da metin değil): :f', ['f' => implode(', ', $scan['skipped'])]) }}</p>
                @endif
            @endif
        </section>

        <section class="np-card np-rise flex flex-col gap-4 !p-6">
            <div><h2 class="text-[16px] font-bold">{{ __('Hazır kurallar') }}</h2>
                <p class="mt-0.5 text-[13px] np-muted">{{ __('Uygulamanın standart .htaccess dosyasını sitenin kök klasörüne yazar. Var olan dosya yedeklenmeden değiştirilmez.') }}</p></div>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($info['templates'] as $t)
                    <button type="button" wire:key="t-{{ $t['key'] }}" wire:click="useTemplate('{{ $t['key'] }}')" class="flex flex-col items-start gap-1 rounded-2xl border p-4 text-left transition hover:-translate-y-0.5" style="border-color:var(--border)" wire:loading.attr="disabled" wire:target="useTemplate">
                        <span class="text-[15px] font-bold">{{ $t['title'] }}</span>
                        <span class="text-[12px] np-muted">{{ $t['note'] }}</span>
                    </button>
                @endforeach
            </div>
            @unless ($site['on'])<p class="text-[12px] np-muted">{{ __('Kurallar yalnızca site Apache arkasındayken etkili olur.') }}</p>@endunless
        </section>

        <section class="np-card np-rise flex flex-col gap-3 !p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="text-[16px] font-bold">{{ __('Son Apache hataları') }}</h2>
                    <p class="mt-0.5 text-[13px] np-muted">{{ __('Hesabın tüm Apache sitelerinin hataları (~/logs/apache-error.log). 500 hatasının nedeni genellikle burada yazar.') }}</p></div>
                <button type="button" wire:click="loadInfo" class="np-btn !px-2.5 !py-2" aria-label="{{ \App\Support\Locale::c('Yenile', 'liste') }}"><x-icon name="refresh" :size="15" /></button>
            </div>
            @if (count($info['log']))
                <pre class="max-h-[320px] overflow-auto whitespace-pre-wrap break-all rounded-2xl p-4 font-mono text-[12px] leading-[1.6]" style="background:var(--surface-2)">{{ implode("\n", $info['log']) }}</pre>
            @else
                <p class="text-sm np-muted">{{ __('Kayıt yok.') }}</p>
            @endif
        </section>
    @elseif (! $error)
        <p class="text-sm np-muted">{{ __('Henüz alan adı yok.') }}</p>
    @endif

    @if (in_array($modal, ['on', 'off', 'fix'], true))
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-{{ $modal }}">
            <div role="dialog" aria-modal="true" aria-labelledby="ap-title" class="np-rise w-full max-w-[500px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                @if ($modal === 'on')
                    <h2 id="ap-title" class="text-xl font-bold">{{ __(':h Apache\'ye alınsın mı?', ['h' => $host]) }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Sitenin .htaccess dosyaları geçerli olur. Önce denetimi çalıştırman önerilir: php_value gibi satırlar 500 hatası verir. İstediğin an nginx\'e geri dönebilirsin.') }}</p>
                @elseif ($modal === 'off')
                    <h2 id="ap-title" class="text-xl font-bold">{{ __(':h nginx\'e döndürülsün mü?', ['h' => $host]) }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('.htaccess kuralları (yönlendirmeler, kalıcı bağlantılar, erişim kuralları) artık uygulanmaz. Dosyalar silinmez.') }}</p>
                @else
                    <h2 id="ap-title" class="text-xl font-bold">{{ __('.htaccess dosyaları düzeltilsin mi?') }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Sorunlu satırlar yoruma alınır, php_value / php_flag ayarları aynı klasördeki .user.ini dosyasına taşınır. Her dosyanın özgünü yanına .np-yedek-tarih uzantısıyla kaydedilir. "Desteklenmiyor" satırlarına dokunulmaz.') }}</p>
                @endif
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    @if ($modal === 'fix')
                        <button type="button" wire:click="fix" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="fix">{{ __('Düzelt') }}</button>
                    @else
                        <button type="button" wire:click="apply" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="apply">{{ $modal === 'on' ? __('Apache\'ye al') : __('nginx\'e döndür') }}</button>
                    @endif
                </div>
            </div>
        </div>
    @elseif ($modal === 'template' && $tplPicked)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-t">
            <div role="dialog" aria-modal="true" aria-labelledby="tp-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="tp-title" class="text-xl font-bold">{{ __('Sitede zaten bir .htaccess var') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __(':t kuralları yazılırsa mevcut dosya yanına yedeklenir (.htaccess.np-yedek-tarih) ve yerine yenisi konur.', ['t' => $tplPicked['title']]) }}</p>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="overwriteTemplate" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="overwriteTemplate">{{ __('Yedekle ve yaz') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
