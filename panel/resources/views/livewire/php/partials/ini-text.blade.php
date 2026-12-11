{{-- php.ini metin düzenleyici: satır numaraları, Tab, Ctrl+S. Kaydetmeden önce sunucuda PHP'ye denetilir. --}}
<section class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_300px]">
    <div class="flex min-w-0 flex-col gap-3">
        <details class="np-card !p-0 overflow-hidden">
            <summary class="cursor-pointer px-5 py-3.5 text-sm font-bold">{{ __('php.ini nasıl düzenlenir?') }}</summary>
            <div class="grid gap-x-8 gap-y-3 border-t px-5 py-4 text-[13px] md:grid-cols-2" style="border-color:var(--border)">
                <div>{!! \App\Support\Locale::html(':title :semi ile başlayan satırı PHP yok sayar. Bir ayarı :enable için baştaki :semi işaretini sil:', ['title' => '<strong>'.e(__('Yorum satırı:')).'</strong>', 'semi' => '<span class="font-mono">;</span>', 'enable' => '<strong>'.e(__('etkinleştirmek')).'</strong>']) !!}
                    <div class="mt-1.5 rounded-lg px-3 py-2 font-mono text-[12px]" style="background:var(--surface-2)"><span class="np-muted">{{ __(';max_input_vars = 1000') }}</span> &nbsp;→&nbsp; max_input_vars = 3000</div>
                    {!! \App\Support\Locale::html('Devre dışı bırakmak için satırın başına :semi ekle.', ['semi' => '<span class="font-mono">;</span>']) !!}</div>
                <div>{!! \App\Support\Locale::html(':title :fmt, satır başına bir ayar. Aynı ayar birden çok kez yazılırsa :last geçerli olur.', ['title' => '<strong>'.e(__('Biçim:')).'</strong>', 'fmt' => '<span class="font-mono">'.e(__('ayar = değer')).'</span>', 'last' => '<strong>'.e(__('en alttaki')).'</strong>']) !!}</div>
                <div><strong>{{ __('Açık/kapalı:') }}</strong> <span class="font-mono">On</span> / <span class="font-mono">Off</span> {{ __('(ya da 1 / 0).') }} <strong>{{ __('Boyutlar:') }}</strong> <span class="font-mono">128M</span>, <span class="font-mono">1G</span> (K, M, G). <strong>{{ __('Süreler:') }}</strong> {{ __('saniye.') }}</div>
                <div>{!! \App\Support\Locale::html(':title tırnak içinde yazılır: :ex. Tırnak kapatılmazsa dosya kaydedilmez.', ['title' => '<strong>'.e(__('Metin değerleri')).'</strong>', 'ex' => '<span class="font-mono">date.timezone = &quot;Europe/Istanbul&quot;</span>']) !!}</div>
                <div>{!! \App\Support\Locale::html(':title (:a, :b) yalnızca okumayı kolaylaştırır; ayarın hangi bölümde olduğu önemli değildir.', ['title' => '<strong>'.e(__('Bölüm başlıkları')).'</strong>', 'a' => '<span class="font-mono">[PHP]</span>', 'b' => '<span class="font-mono">[opcache]</span>']) !!}</div>
                <div>{!! \App\Support\Locale::html(':title burada değil, :link sayfasından açılıp kapatılır (her eklentinin kendi dosyası vardır).', ['title' => '<strong>'.e(__('Eklentiler')).'</strong>', 'link' => '<a href="'.e(route('php.extensions', ['surum' => $version])).'" wire:navigate class="underline">'.e(__('Eklentiler')).'</a>']) !!}</div>
                <div>{!! \App\Support\Locale::html(':title :a, :b, geçici klasör ve hata günlüğü her hesap için ayrıca belirlenir ve buradaki değeri ezer; hesap güvenliği bu yüzden bu dosyaya bağlı değildir.', ['title' => '<strong>'.e(__('Hesap ayarları:')).'</strong>', 'a' => '<span class="font-mono">open_basedir</span>', 'b' => '<span class="font-mono">disable_functions</span>']) !!}</div>
                <div>{!! \App\Support\Locale::html(':title bu sürümü kullanan siteler kesintisiz yeniden yüklenir; PHP dosyayı okuyamazsa kaydedilmez. Bir şey ters giderse sağdaki yedeklerden geri dön.', ['title' => '<strong>'.e(__('Kaydedince')).'</strong>']) !!}</div>
            </div>
        </details>

        @if ($overridden)
            <div class="flex items-start gap-2.5 rounded-xl px-4 py-3 text-[13px]" style="background:var(--info-soft)">
                <span class="mt-0.5" style="color:var(--info)"><x-icon name="alert" :size="17" /></span>
                <span>{!! \App\Support\Locale::html('Şu ayarlar :tab sekmesinden değiştirilmiş ve :file dosyasında tutuluyor; burada yazacağın değeri ezerler:', ['tab' => '<strong>'.e(__('Form')).'</strong>', 'file' => '<span class="font-mono">99-nonepanel.ini</span>']) !!}
                    <span class="font-mono">{{ implode(', ', $overridden) }}</span>{{ __('. Bu dosyadaki değerin geçerli olması için Form\'da "Varsayılana dön"ü kullan.') }}</span>
            </div>
        @endif
        @if ($rawError)
            <div class="flex items-start gap-2.5 rounded-xl px-4 py-3 text-[13px]" role="alert" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="alert" :size="17" /><span class="break-words">{{ $rawError }}</span></div>
        @endif

        <div class="np-card !p-0 overflow-hidden"
            x-data="{
                lines: 1,
                count() { this.lines = ($refs.ta.value.match(/\n/g) || []).length + 1 },
                tab(e) { const t = e.target, s = t.selectionStart; t.setRangeText('    ', s, t.selectionEnd, 'end'); t.dispatchEvent(new Event('input')) },
                pos: '1:1',
                caret() { const t = $refs.ta, b = t.value.slice(0, t.selectionStart).split('\n'); this.pos = b.length + ':' + (b.at(-1).length + 1) },
            }" x-init="count()">
            <div class="flex items-center justify-between gap-3 border-b px-4 py-2.5 text-[12px] np-muted" style="border-color:var(--border)">
                <span class="truncate font-mono">{{ $rawPath }}</span>
                <span class="flex-none font-mono"><span x-text="lines"></span> {{ __('satır ·') }} <span x-text="pos"></span></span>
            </div>
            <div class="relative flex h-[62vh] min-h-[360px]">
                <pre aria-hidden="true" x-ref="gut" class="pointer-events-none m-0 flex-none select-none overflow-hidden border-r px-3 py-3 text-right font-mono text-[12.5px] leading-[1.6] np-muted"
                    style="border-color:var(--border);background:var(--surface-2);min-width:3.6rem" x-text="Array.from({ length: lines }, (_, i) => i + 1).join('\n')"></pre>
                <textarea x-ref="ta" wire:model="raw" spellcheck="false" autocapitalize="off" autocomplete="off" wrap="off" aria-label="{{ __('php.ini içeriği') }}"
                    class="np-scroll h-full min-w-0 flex-1 resize-none border-0 bg-transparent px-4 py-3 font-mono text-[12.5px] leading-[1.6] outline-none" style="color:var(--text);tab-size:4"
                    x-on:input="count()" x-on:keyup="caret()" x-on:click="caret()" x-on:scroll="$refs.gut.scrollTop = $el.scrollTop"
                    x-on:keydown.tab.prevent="tab($event)" x-on:keydown.ctrl.s.prevent="$wire.askSaveRaw()" x-on:keydown.meta.s.prevent="$wire.askSaveRaw()">{{ $raw }}</textarea>
            </div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-[12px] np-muted">{{ __('Ctrl+S ile kaydet. Kaydetmeden önce PHP bu dosyayı dener; hata varsa dosya değişmez.') }}</p>
            <div class="flex gap-2.5">
                <button type="button" wire:click="loadRaw" class="np-btn" wire:loading.attr="disabled">{{ __('Değişiklikleri at') }}</button>
                <button type="button" wire:click="askSaveRaw" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="askSaveRaw,saveRaw">{{ __('Kaydet') }}</button>
            </div>
        </div>
    </div>

    <aside class="np-card flex flex-col gap-3">
        <h2 class="text-lg font-bold">{{ __('Yedekler') }}</h2>
        <p class="text-[13px] np-muted">{{ __('Her kayıttan önce alınır; son 10 yedek tutulur.') }}</p>
        @forelse ($backups as $b)
            <div class="flex items-center gap-2.5 rounded-xl px-3 py-2.5" style="background:var(--surface-2)" wire:key="bk-{{ $b['name'] }}">
                <div class="min-w-0 flex-1">
                    <div class="text-[13px] font-semibold">{{ \Illuminate\Support\Carbon::parse($b['at'])->translatedFormat('j M H:i:s') }}</div>
                    <div class="text-[12px] np-muted">{{ \App\Support\Locale::num($b['size'] / 1024, 1) }} KB</div>
                </div>
                <button type="button" wire:click="askRestore('{{ $b['name'] }}')" class="np-btn !h-9 !px-3 text-[13px]">{{ __('Geri yükle') }}</button>
            </div>
        @empty
            <p class="text-[13px] np-muted">{{ __('Henüz yedek yok.') }}</p>
        @endforelse
    </aside>

    @if ($confirmRaw)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('confirmRaw', false)" wire:key="raw-confirm">
            <div role="dialog" aria-modal="true" aria-labelledby="rc-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="rc-title" class="text-xl font-bold">{{ __('php.ini kaydedilsin mi?') }}</h2>
                <p class="mt-2 text-sm np-muted">
                    <span class="font-mono" style="color:var(--success)">+{{ $diff['added'] }}</span> /
                    <span class="font-mono" style="color:var(--accent-text)">−{{ $diff['removed'] }}</span> {{ __('satır.') }}
                    {{ __('PHP :v kullanan tüm siteler kesintisiz yeniden yüklenir. Önceki hali yedeklenir.', ['v' => $version]) }}
                </p>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('confirmRaw', false)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="saveRaw" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Kaydet') }}</button></div>
            </div>
        </div>
    @endif
    @if ($restoring)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('restoring', null)" wire:key="raw-restore">
            <div role="dialog" aria-modal="true" aria-labelledby="rr-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="rr-title" class="text-xl font-bold">{{ __('Yedek geri yüklensin mi?') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('php.ini :t tarihindeki haline döner. Şu anki hali de yedeklenir; düzenleyicideki kaydedilmemiş değişiklikler kaybolur.', ['t' => \Illuminate\Support\Carbon::parse(collect($backups)->firstWhere('name', $restoring)['at'] ?? now())->translatedFormat('j F H:i:s')]) }}</p>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('restoring', null)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="restore" class="np-btn np-btn-primary">{{ __('Geri yükle') }}</button></div>
            </div>
        </div>
    @endif
</section>
