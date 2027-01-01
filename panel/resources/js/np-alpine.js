// CSP uyumlu Alpine bileşenleri (karar #108). Panel Livewire'ın CSP derlemesiyle çalışır: HTML özniteliklerinde
// ok fonksiyonu, düzenli ifade, birden çok deyim, şablon dizgisi ve window/document/Math gibi genel nesneler
// kullanılamaz. Bu tür mantık burada adlandırılmış bileşen, yardımcı ($...) ve yönerge (x-np-...) olarak durur.
// Sunucudan gelen değerler data-* öznitelikleriyle okunur. Denetim: tools/cspcheck (Blade ifadelerini
// Livewire'ın kendi CSP ayrıştırıcısından geçirir).

const t = (k, fb) => (window.npT && window.npT[k]) || fb;

function livewireOf(el) {
    const root = el.closest('[wire\\:id]');
    return root && window.Livewire ? window.Livewire.find(root.getAttribute('wire:id')) : null;
}

function download(name, text, type) {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([text], { type: type || 'text/plain' }));
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 2000);
}

function fmtClock(ms, tz) {
    const loc = document.documentElement.lang === 'en' ? 'en-GB' : 'tr-TR';
    try { return new Date(ms).toLocaleTimeString(loc, { timeZone: tz || undefined }); } catch (e) { return new Date(ms).toLocaleTimeString(loc); }
}

const pad = (n) => String(n).padStart(2, '0');

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    // ---- yardımcılar
    Alpine.magic('reload', () => () => window.location.reload());
    Alpine.magic('download', () => (name, text, type) => download(name, text, type));
    Alpine.magic('copy', (el) => (text) => {
        const done = () => window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'ok', message: t('copied', 'Kopyalandı.') } }));
        const v = String(text ?? '');
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(v).then(done); return; }
        const ta = document.createElement('textarea'); ta.value = v; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select();
        try { if (document.execCommand('copy')) done(); } finally { ta.remove(); }
    });
    // Livewire özelliğini gecikmeli ayarla (ör. form gönderildikten sonra pencereyi kapat)
    Alpine.magic('setLater', (el) => (prop, value, ms) => setTimeout(() => livewireOf(el)?.set(prop, value), ms || 0));

    // ---- yönergeler
    // x-np-digits="6": yalnızca rakam, en fazla n karakter (doğrulama kodları)
    Alpine.directive('np-digits', (el, { expression }) => {
        const max = parseInt(expression, 10) || 6;
        el.addEventListener('input', () => {
            const v = el.value.replace(/\D/g, '').slice(0, max);
            if (v !== el.value) el.value = v;
        });
    });
    // x-np-ident: küçük harf, rakam ve alt çizgi (veritabanı adları)
    Alpine.directive('np-ident', (el) => {
        el.addEventListener('input', () => {
            const v = el.value.toLowerCase().replace(/[^a-z0-9_]/g, '');
            if (v !== el.value) el.value = v;
        });
    });

    // x-np-scroll-end: içerik değiştikçe en alta kaydırır (akan günlükler); kullanıcı yukarı kaydırdıysa bırakır
    Alpine.directive('np-scroll-end', (el, _, { cleanup }) => {
        let stick = true;
        const go = () => { if (stick) el.scrollTop = el.scrollHeight; };
        el.addEventListener('scroll', () => { stick = el.scrollTop + el.clientHeight >= el.scrollHeight - 24; });
        const o = new MutationObserver(go);
        o.observe(el, { childList: true, characterData: true, subtree: true });
        requestAnimationFrame(go);
        cleanup(() => o.disconnect());
    });

    // ---- yerleşim
    Alpine.data('npThemeToggle', () => ({
        dark: (window.npTheme ? window.npTheme.get() : 'dark') !== 'light',
        toggle() { this.dark = window.npTheme.toggle() === 'dark'; },
    }));

    // Yan menü: daraltma (yalnızca simgeler, tarayıcıda hatırlanır, Ctrl+B) ve menü içinde arama.
    // Arama etiketlerde ve grup adlarında Türkçe harf duyarsız eşleşir; eşleşen grup kendiliğinden açılır,
    // Enter ilk sonuca gider, Esc aramayı temizler. Aynı bileşen mobil "Diğer" panelindeki menüde de durum taşır.
    const npFold = (v) => String(v || '').toLocaleLowerCase('tr').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ı/g, 'i');
    Alpine.data('npSide', () => ({
        open: null,
        hits: {},
        q: '',
        none: false,
        mini: false,
        init() {
            this.open = this.$el.dataset.open || null;
            try { this.mini = localStorage.getItem('np-side') === 'mini'; } catch (_) {}
        },
        // Etiket balonu: daraltılmış menüde simgenin adı (gruplarda grup adı, rozet varsa sayısı) sağında görünür.
        // Yan menü kaydırılabilir olduğundan balon body'de, sabit konumda durur (taşmada kırpılmaz).
        tipEl() {
            let el = document.querySelector('body > .np-tip');
            if (!el) {
                el = document.createElement('div');
                el.className = 'np-tip';
                el.setAttribute('role', 'tooltip');
                document.body.appendChild(el);
            }
            return el;
        },
        tip(e) {
            const t = e.target.closest ? e.target.closest('[data-np-tip], .np-nav a, .np-nav button, .np-nav .np-soon, .np-side-find label, .np-side-brand') : null;
            if (!t || !this.$root.contains(t)) return this.untip();
            let text = t.dataset.npTip || '';
            if (!text && !this.mini) return this.untip();
            if (!text) {
                const g = t.tagName === 'BUTTON' && t.closest('[data-np-group]');
                text = (g && g.dataset.npLabel) || t.dataset.npItem || t.getAttribute('aria-label') || '';
                if (!text) { const i = t.querySelector('input'); text = (i && i.getAttribute('aria-label')) || t.textContent.trim(); }
                const b = t.querySelector('[data-np-badge]');
                if (b && b.textContent.trim()) text += ' · ' + b.textContent.trim();
                if (g) text += '  ›';
            }
            const el = this.tipEl(), r = t.getBoundingClientRect();
            el.textContent = text;
            el.style.left = (this.$root.getBoundingClientRect().right + 8) + 'px';
            el.style.top = (r.top + r.height / 2) + 'px';
            el.classList.add('is-on');
        },
        untip() { const el = document.querySelector('body > .np-tip'); if (el) el.classList.remove('is-on'); },
        toggleMini() {
            this.untip();
            this.mini = !this.mini;
            try { localStorage.setItem('np-side', this.mini ? 'mini' : 'full'); } catch (_) {}
            if (this.mini) document.documentElement.dataset.side = 'mini';
            else delete document.documentElement.dataset.side;
            if (this.mini) this.clear();
        },
        // daraltılmışken bir grup ya da arama simgesine basılınca menü açılır
        onClick(e) {
            if (!this.mini) return;
            const g = e.target.closest('[data-np-group] > button, [data-np-find]');
            if (!g) return;
            this.toggleMini();
            if (g.hasAttribute('data-np-find')) this.$nextTick(() => this.$refs.find && this.$refs.find.focus());
        },
        search() {
            const q = npFold(this.q).trim();
            const hits = {};
            let any = false;
            this.$root.querySelectorAll('[data-np-item]').forEach((el) => {
                const grp = el.closest('[data-np-group]');
                const ok = !q || npFold(el.dataset.npItem).includes(q) || (grp && npFold(grp.dataset.npLabel).includes(q));
                el.classList.toggle('np-nohit', !ok); // [hidden] .np-nav a {display:flex} karşısında etkisiz
                if (ok && q) any = true;
                if (ok && q && grp) hits[grp.dataset.npGroup] = true;
            });
            this.$root.querySelectorAll('[data-np-group]').forEach((g) => {
                g.classList.toggle('np-nohit', !!q && !hits[g.dataset.npGroup]);
            });
            this.hits = hits;
            this.none = !!q && !any;
        },
        clear() { this.q = ''; this.search(); },
        go() {
            const a = Array.from(this.$root.querySelectorAll('[data-np-item]')).find((el) => el.tagName === 'A' && !el.closest('.np-nohit'));
            if (!a) return;
            this.clear();
            this.$refs.find && this.$refs.find.blur();
            // bağlantıya gerçek bir tıklama gibi bas/bırak/tıkla: wire:navigate kendi gezinmesini yapar
            // (Livewire.navigate'i tuş olayından çağırmak bazen düşüyordu)
            setTimeout(() => {
                ['mousedown', 'mouseup', 'click'].forEach((type) => a.dispatchEvent(new MouseEvent(type, { bubbles: true, cancelable: true, view: window, button: 0 })));
            }, 30);
        },
        key(e) {
            // yazı alanlarında ve web terminalinde Ctrl+B kendi işini yapar (ör. tmux önek tuşu)
            const t = e.target;
            if (t && t.closest && t.closest('input, textarea, select, [contenteditable], .xterm')) return;
            if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && (e.key === 'b' || e.key === 'B')) {
                e.preventDefault();
                this.toggleMini();
            }
        },
    }));

    // İzleme grafiği (#123): fareyle en yakın örneğin zamanı ve değerleri. data-hover: [{x (0–1), t, v: []}],
    // data-names: seri adları, data-unit: pct | load | bytes
    Alpine.data('npChart', () => ({
        on: false,
        lineStyle: '',
        tipStyle: '',
        text: '',
        init() {
            try { this.pts = JSON.parse(this.$el.dataset.hover || '[]'); } catch (_) { this.pts = []; }
            try { this.names = JSON.parse(this.$el.dataset.names || '[]'); } catch (_) { this.names = []; }
            this.unit = this.$el.dataset.unit || 'pct';
            this.nf = new Intl.NumberFormat(document.documentElement.lang || undefined, { maximumFractionDigits: 1 });
        },
        fmt(v) {
            if (this.unit === 'pct') return '%' + this.nf.format(v);
            if (this.unit === 'load') return new Intl.NumberFormat(document.documentElement.lang || undefined, { maximumFractionDigits: 2 }).format(v);
            const u = [t('bps', 'B/sn'), t('kbps', 'KB/sn'), t('mbps', 'MB/sn'), t('gbps', 'GB/sn')];
            let i = 0;
            while (v >= 1024 && i < 3) { v /= 1024; i++; }
            return this.nf.format(v) + ' ' + u[i];
        },
        move(e) {
            if (!this.pts.length) return;
            const plot = this.$refs.plot.getBoundingClientRect(), root = this.$root.getBoundingClientRect();
            const fx = (e.clientX - plot.left) / plot.width;
            let best = null, bd = 1;
            for (const p of this.pts) { const d = Math.abs(p.x - fx); if (d < bd) { bd = d; best = p; } }
            if (!best || bd > 0.04) { this.on = false; return; }
            const left = plot.left - root.left + best.x * plot.width;
            this.lineStyle = 'left:' + left + 'px';
            this.tipStyle = 'left:' + Math.min(Math.max(left, 70), root.width - 70) + 'px';
            this.text = best.t + ' · ' + best.v.map((v, i) => (this.names.length > 1 ? this.names[i] + ' ' : '') + this.fmt(v)).join(' · ');
            this.on = true;
        },
        leave() { this.on = false; },
    }));

    Alpine.data('npToasts', () => ({
        items: [],
        add(d) {
            const id = Date.now() + Math.random();
            this.items.push(Object.assign({ id }, d));
            if (d.type !== 'error') setTimeout(() => this.remove(id), 4000);
            while (this.items.length > 3) this.items.shift();
        },
        remove(id) { this.items = this.items.filter((i) => i.id !== id); },
    }));

    // oturum flaşını toast olarak göster: data-type, data-message
    Alpine.data('npFlash', () => ({
        init() {
            const d = { type: this.$el.dataset.type || 'ok', message: this.$el.dataset.message || '' };
            if (d.message) this.$nextTick(() => this.$dispatch('toast', d));
        },
    }));

    // menüde açık grup: data-open
    // Sekmeler (0.1.5): seçim tarayıcıda hatırlanır. data-key: saklama adı, data-first: varsayılan sekme
    Alpine.data('npTabs', () => ({
        t: '', k: 'np.tabs',
        init() {
            const d = this.$el.dataset;
            this.t = d.first || '';
            this.k = d.key || 'np.tabs';
            try { const v = localStorage.getItem(this.k); if (v && this.$el.querySelector('[data-tab="' + v + '"]')) this.t = v; } catch (_) {}
        },
        sel(id) { this.t = id; try { localStorage.setItem(this.k, id); } catch (_) {} },
        is(id) { return this.t === id; },
        tabCls(id) { return this.t === id ? 'np-tab-on' : 'np-muted'; },
    }));
    Alpine.data('npNav', () => ({ open: null, init() { this.open = this.$el.dataset.open || null; } }));

    // komut paleti (Ctrl K)
    Alpine.data('npSheet', () => ({
        sheet: false, q: '',
        show() { this.sheet = true; this.$nextTick(() => this.$refs.q && this.$refs.q.focus()); },
        match(text) { return String(text || '').includes(this.q.toLocaleLowerCase(document.documentElement.lang === 'en' ? 'en' : 'tr')); },
    }));

    // komut paleti (Ctrl/⌘ K, masaüstü): öğeler Blade'den (data-text), süzme ve klavye burada.
    // Sorgu boşken yalnızca sayfalar; hesaplar/alan adları yazınca çıkar.
    Alpine.data('npPalette', () => ({
        open: false, q: '', idx: 0, empty: false,
        init() {
            this._k = (e) => {
                if ((e.ctrlKey || e.metaKey) && !e.altKey && String(e.key).toLowerCase() === 'k') { e.preventDefault(); this.show(); }
            };
            window.addEventListener('keydown', this._k);
            this.$watch('q', () => { this.idx = 0; this.filter(); });
        },
        destroy() { window.removeEventListener('keydown', this._k); },
        show() {
            if (window.matchMedia('(max-width: 1023px)').matches) return; // mobilde "Diğer" paneli var
            this.open = true; this.q = ''; this.idx = 0;
            this.$nextTick(() => { this.filter(); this.$refs.q.focus(); });
        },
        close() { this.open = false; },
        items() { return Array.from(this.$refs.list.querySelectorAll('[data-text]')); },
        visible() { return this.items().filter((el) => !el.hidden); },
        filter() {
            const lang = document.documentElement.lang === 'en' ? 'en' : 'tr';
            const words = this.q.toLocaleLowerCase(lang).trim().split(/\s+/).filter(Boolean);
            let n = 0;
            for (const el of this.items()) {
                const ok = words.every((w) => el.dataset.text.includes(w));
                el.hidden = !ok || (!words.length && el.dataset.kind !== 'page');
                if (!el.hidden) n++;
            }
            this.empty = n === 0;
            this.mark();
        },
        mark() {
            this.items().forEach((el) => el.removeAttribute('aria-selected'));
            const v = this.visible()[this.idx];
            if (v) { v.setAttribute('aria-selected', 'true'); v.scrollIntoView({ block: 'nearest' }); }
        },
        move(d) { const n = this.visible().length; if (!n) return; this.idx = (this.idx + d + n) % n; this.mark(); },
        // wire:navigate bağlantısı kodla tıklanınca gezinmez (basma/bırakma bekler): doğrudan Livewire ile
        go() {
            const v = this.visible()[this.idx]; const a = v && v.querySelector('a');
            if (!a) return;
            const href = a.href;
            this.open = false;
            // palet (ve odak tuzağı) kapandıktan sonra: aynı anda başlarsa bazı sayfalarda gezinme düşüyor
            setTimeout(() => { if (window.Livewire && window.Livewire.navigate) window.Livewire.navigate(href); else window.location.href = href; }, 60);
        },
    }));

    // ---- saatler ve sayaçlar
    // canlı sunucu saati: data-time (ISO), data-tz
    // NonePanel kendini güncellerken/geri alırken durum yoklayıcı (karar #126): panel o sırada yeniden kurulduğu
    // için hata ve bakım (503) yanıtları "sürüyor" sayılır; iş bitince sayfa yeniden yüklenir (yeni dosyalar gelsin)
    Alpine.data('npSelfUpd', () => ({
        phase: '', since: 0, timer: null, url: '', labels: {},
        init() {
            this.labels = { ...this.$el.dataset };
            this.url = this.$el.dataset.url;
            this.phase = this.$el.dataset.phase || '';
            this.since = Date.now();
            this.timer = setInterval(() => this.tick(), 4000);
        },
        destroy() { clearInterval(this.timer); },
        async tick() {
            try {
                const r = await fetch(this.url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
                if (r.status === 401 || r.status === 419 || r.redirected) { location.reload(); return; }
                if (!r.ok) return;
                const j = await r.json();
                if (j.phase) this.phase = j.phase;
                if (!j.running && Date.now() - this.since > 3000) { clearInterval(this.timer); location.reload(); }
            } catch (e) { /* panel yeniden başlıyor */ }
        },
        label() { return this.labels['l' + this.phase] || this.labels.ldefault || ''; },
    }));

    // menü sırası düzenleyicisi (karar #134)
    Alpine.data('npMenuOrder', () => ({
        items: [], open: null, dirty: false, moved: null,
        init() { this.items = JSON.parse(this.$el.dataset.items || '[]'); },
        reload(items) { this.items = items || []; this.dirty = false; this.open = null; },
        toggle(k) { this.open = this.open === k ? null : k; },
        swap(list, a, b) { if (b < 0 || b >= list.length) return; const t = list[a]; list[a] = list[b]; list[b] = t; this.dirty = true; },
        flash(k) { this.moved = k; clearTimeout(this._t); this._t = setTimeout(() => { this.moved = null; }, 1200); },
        move(i, d) { const it = this.items[i]; this.swap(this.items, i, i + d); this.flash(it.key); },
        moveSub(i, j, d) { const it = this.items[i], c = it.children[j]; this.swap(it.children, j, j + d); this.flash(it.key + '/' + c.id); },
        save() {
            const sub = {};
            this.items.forEach((it) => { if (it.children.length) sub[it.key] = it.children.map((c) => c.id); });
            this.$wire.save({ top: this.items.map((it) => it.key), sub }).then(() => { this.dirty = false; });
        },
    }));

    // genel bakış kartları: sıra, gizleme, küçültme; kullanıcıya kaydedilir. DOM yerinde kalır (Livewire
    // yenilemeleri bozulmasın), görünen sıra CSS order ile verilir.
    Alpine.data('npDash', () => ({
        ids: [], order: [], hidden: [], collapsed: [], drag: null, target: null,
        init() {
            const d = this.$el.dataset;
            this.ids = JSON.parse(d.ids || '[]');
            const l = JSON.parse(d.layout || '{}');
            this.hidden = (l.hidden || []).filter((i) => this.ids.includes(i));
            this.collapsed = (l.collapsed || []).filter((i) => this.ids.includes(i));
            this.order = this.norm(l.order || []);
        },
        // kayıtlı sırada olmayan (yeni eklenen) kartı varsayılandaki komşusunun arkasına koy
        norm(o) {
            const out = o.filter((i) => this.ids.includes(i));
            this.ids.forEach((id, k) => {
                if (out.includes(id)) return;
                let at = 0;
                for (let j = k - 1; j >= 0; j--) { const p = out.indexOf(this.ids[j]); if (p >= 0) { at = p + 1; break; } }
                out.splice(at, 0, id);
            });
            return out;
        },
        pos(id) { return 'order:' + this.order.indexOf(id); },
        shown(id) { return !this.hidden.includes(id); },
        open(id) { return !this.collapsed.includes(id); },
        foldCls(id) { return this.collapsed.includes(id) ? '-rotate-90' : ''; },
        dragCls(id) { return this.drag === id ? 'np-w-dragging' : (this.target === id ? 'np-w-target' : ''); },
        // küçültülen kart satırdaki komşusunun yüksekliğine uzamaz (0.1.5)
        wCls(id) { return (this.dragCls(id) + (this.collapsed.includes(id) ? ' np-w-folded' : '')).trim(); },
        fold(id) { this.collapsed = this.collapsed.includes(id) ? this.collapsed.filter((x) => x !== id) : [...this.collapsed, id]; this.save(); },
        hide(id) { if (!this.hidden.includes(id)) this.hidden = [...this.hidden, id]; this.save(); },
        unhide(id) { this.hidden = this.hidden.filter((x) => x !== id); this.save(); },
        move(id, d) {
            const vis = this.order.filter((x) => this.shown(x));
            const k = vis.indexOf(id), other = vis[k + d];
            if (k < 0 || !other) return;
            const o = [...this.order], a = o.indexOf(id), b = o.indexOf(other);
            o[a] = other; o[b] = id;
            this.order = o; this.save();
            this.$nextTick(() => { const el = this.$root.querySelector('[data-w="' + id + '"]'); if (el) el.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); });
        },
        start(e, id) {
            this.drag = id;
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', id);
            const card = e.target.closest('[data-w]');
            if (card) e.dataTransfer.setDragImage(card, 24, 24);
        },
        over(e, id) { if (!this.drag || this.drag === id) return; e.preventDefault(); e.dataTransfer.dropEffect = 'move'; this.target = id; },
        leave(id) { if (this.target === id) this.target = null; },
        drop(e, id) {
            e.preventDefault();
            const from = this.drag;
            this.end();
            if (!from || from === id) return;
            const o = this.order.filter((x) => x !== from), was = this.order.indexOf(from), at = o.indexOf(id);
            o.splice(was < this.order.indexOf(id) ? at + 1 : at, 0, from);
            this.order = o; this.save();
        },
        end() { this.drag = null; this.target = null; },
        reset() { this.order = [...this.ids]; this.hidden = []; this.collapsed = []; this.save(); },
        save() { this.$wire.saveLayout({ order: this.order, hidden: this.hidden, collapsed: this.collapsed }); },
    }));

    // kılavuz: "/" ile aramaya odaklan (#141)
    Alpine.data('npDocs', () => ({
        focus() { const q = this.$refs.q; if (q) { q.focus(); q.scrollIntoView({ block: 'nearest' }); } },
        key(e) {
            const t = e.target && e.target.tagName;
            if (e.key === '/' && t !== 'INPUT' && t !== 'TEXTAREA' && t !== 'SELECT') { e.preventDefault(); this.focus(); }
        },
    }));

    // kılavuz: "bu sayfada" listesinde görünen başlığı işaretler (#141)
    Alpine.data('npTocSpy', () => ({
        active: '',
        init() {
            const ids = [...this.$el.querySelectorAll('a[data-id]')].map((a) => a.dataset.id);
            const heads = ids.map((id) => document.getElementById(id)).filter(Boolean);
            if (!heads.length || !('IntersectionObserver' in window)) return;
            this.active = ids[0];
            this._o = new IntersectionObserver((es) => {
                es.forEach((e) => { if (e.isIntersecting) this.active = e.target.id; });
            }, { rootMargin: '-90px 0px -65% 0px' });
            heads.forEach((h) => this._o.observe(h));
        },
        destroy() { if (this._o) this._o.disconnect(); },
    }));

    // "i" bilgi baloncuğu (#143): tıklayınca açılır/kapanır, fareyle üzerine gelince de görünür
    // Açılır kutular (bildirim zili, rehber): kayıtlı bileşen; Livewire her yenilemede kökü yeniden
    // işlediğinde satır içi x-data nesnesi "Undefined variable: open" uyarısı verebiliyordu (0.1.8)
    Alpine.data('npOpen', () => ({
        open: false,
        init() { this.open = this.$root.dataset.open === '1'; },
        toggle() { this.open = !this.open; },
        close() { this.open = false; },
    }));

    // Metin düzenleyici (x-md-editor): seçimi Markdown işaretleriyle sarar, satır başına ekler
    Alpine.data('npMdEditor', () => ({
        ta() { return document.getElementById(this.$root.dataset.target); },
        put(el, v, s, e) { el.value = v; el.focus(); el.setSelectionRange(s, e); el.dispatchEvent(new Event('input', { bubbles: true })); },
        wrap(a, b) {
            const el = this.ta(); if (!el) return;
            const s = el.selectionStart, e = el.selectionEnd, sel = el.value.slice(s, e) || '';
            this.put(el, el.value.slice(0, s) + a + sel + b + el.value.slice(e), s + a.length, s + a.length + sel.length);
        },
        line(p) {
            const el = this.ta(); if (!el) return;
            const s = el.selectionStart, e = el.selectionEnd, v = el.value;
            const from = v.lastIndexOf('\n', s - 1) + 1, to = e;
            const block = v.slice(from, to).split('\n').map((l, i) => (p === '1. ' ? (i + 1) + '. ' : p) + l).join('\n');
            this.put(el, v.slice(0, from) + block + v.slice(to), from, from + block.length);
        },
        link() {
            const el = this.ta(); if (!el) return;
            const s = el.selectionStart, e = el.selectionEnd, sel = el.value.slice(s, e) || 'metin';
            const ins = '[' + sel + '](https://)';
            this.put(el, el.value.slice(0, s) + ins + el.value.slice(e), s + sel.length + 3, s + ins.length - 1);
        },
    }));

    Alpine.data('npInfoTip', () => ({
        open: false, pinned: false,
        toggle() { this.pinned = !this.pinned; this.open = this.pinned; },
        hover(on) { if (!this.pinned && window.matchMedia('(hover: hover)').matches) this.open = on; },
        close() { this.pinned = false; this.open = false; },
    }));

    // Genel bakış: servis yörüngesi (gerçek veri; data-state her yenilemede güncellenir)
    // iç halka web+PHP, orta veritabanı/DNS/FTP/e-posta, dış sistem; dönüş = CPU, paket = ağ, boyut = bellek, dalga = başarılı yenileme
    Alpine.data('npOrbit', () => ({
        init() {
            const NS = 'http://www.w3.org/2000/svg', cx = 220, cy = 145, R = [58, 94, 128], SP = [1, 0.66, 0.42], PH = [0, 0.5, 1.2];
            const svg = this.$refs.svg, tipEl = this.$refs.tip, el0 = this.$el;
            const mk = (n, a, p) => { const e = document.createElementNS(NS, n); for (const k in a) e.setAttribute(k, a[k]); p.appendChild(e); return e; };
            const gR = mk('g', {}, svg), gS = mk('g', {}, svg), gP = mk('g', {}, svg), gN = mk('g', {}, svg), gC = mk('g', {}, svg);
            R.forEach((r) => { const c = mk('circle', { cx, cy, r, fill: 'none', 'stroke-dasharray': '2 5', 'stroke-width': 1 }, gR); c.style.stroke = 'var(--border)'; });
            const wave = mk('circle', { cx, cy, r: 22, fill: 'none', 'stroke-width': 2 }, gC);
            const core = mk('circle', { cx, cy, r: 22, 'stroke-width': 1.5 }, gC);
            // ortada sunucu ikonu (0.1.7); sunucu adı ikonun ipucunda
            const ic = mk('g', { transform: 'translate(' + (cx - 7) + ' ' + (cy - 15) + ') scale(0.58)', fill: 'none', 'stroke-width': 2.2, 'stroke-linecap': 'round', 'stroke-linejoin': 'round' }, gC);
            mk('rect', { x: 3, y: 3, width: 18, height: 7, rx: 2 }, ic); mk('rect', { x: 3, y: 14, width: 18, height: 7, rx: 2 }, ic);
            mk('path', { d: 'M7 6.5h.01M7 17.5h.01M11 6.5h6M11 17.5h6' }, ic);
            const t1 = mk('title', {}, ic);
            const t2 = mk('text', { x: cx, y: cy + 12, 'text-anchor': 'middle', 'font-size': 10 }, gC);
            const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const orbitOf = (g) => (g === 'web' || g === 'php' ? 0 : g === 'sys' ? 2 : 1);
            const color = (st, ok) => (!ok ? 'var(--text-muted)' : st === 'on' ? 'var(--success)' : st === 'off' ? 'var(--accent)' : 'var(--text-muted)');
            let S = { ok: true, cpu: 0, rx: 0, tx: 0, svc: [], t: -1 }, nodes = [], packets = [], ang = [0, 0, 0], last = performance.now(), acc = 0, waveAt = -1e9, sig = '';
            const lbl = { off: el0.dataset.lOff || 'stopped', idle: el0.dataset.lIdle || 'disabled' };
            const showTip = (n) => {
                const w = svg.getBoundingClientRect(), k = w.width / 440, s = n.s;
                tipEl.textContent = '';
                const a = document.createElement('div'); a.className = 'font-semibold'; a.textContent = s.n; tipEl.appendChild(a);
                const b = document.createElement('div'); b.className = 'font-mono np-muted';
                b.textContent = s.u + ' · ' + (s.s === 'on' ? s.m + ' MB · ' + s.d : lbl[s.s]); tipEl.appendChild(b);
                tipEl.classList.remove('hidden');
                tipEl.style.left = Math.max(0, Math.min(n.x * k + 12, w.width - tipEl.offsetWidth)) + 'px';
                tipEl.style.top = Math.max(0, n.y * k - 48) + 'px';
            };
            const hideTip = () => tipEl.classList.add('hidden');
            const build = () => {
                gS.textContent = ''; gN.textContent = ''; nodes = [];
                const per = [0, 0, 0], idx = [0, 0, 0];
                S.svc.forEach((s) => per[orbitOf(s.g)]++);
                S.svc.forEach((s) => {
                    const o = orbitOf(s.g), k = idx[o]++;
                    const sp = mk('line', { 'stroke-width': 1 }, gS);
                    const c = mk('circle', { r: 4, tabindex: 0 }, gN);
                    c.style.cursor = 'pointer'; c.setAttribute('aria-label', s.n);
                    const n = { o, base: (k / per[o]) * Math.PI * 2 + PH[o], c, sp, x: cx, y: cy, s };
                    c.addEventListener('mouseenter', () => showTip(n)); c.addEventListener('focus', () => showTip(n));
                    c.addEventListener('mouseleave', hideTip); c.addEventListener('blur', hideTip);
                    nodes.push(n);
                });
            };
            const read = () => {
                let d; try { d = JSON.parse(el0.dataset.state || '{}'); } catch (e) { return; }
                const ns = (d.svc || []).map((s) => s.u).join(',');
                const prevT = S.t;
                S = { ok: !!d.ok, cpu: +d.cpu || 0, rx: +d.rx || 0, tx: +d.tx || 0, svc: d.svc || [], t: d.t };
                if (ns !== sig) { sig = ns; build(); } else nodes.forEach((n, i) => { n.s = S.svc[i]; });
                if (S.ok && S.t !== prevT) waveAt = performance.now();
                t2.textContent = S.ok ? '%' + Math.round(S.cpu) : '—';
                if (reduce) frame(performance.now());
            };
            const spawn = () => {
                const live = nodes.filter((n) => n.s.s === 'on'); if (!live.length) return;
                const n = live[Math.floor(Math.random() * live.length)];
                const tot = S.rx + S.tx, inb = tot > 0 ? Math.random() < S.rx / tot : Math.random() < 0.5;
                const p = mk('circle', { r: 2.2 }, gP); p.style.fill = inb ? 'var(--chart-disk)' : 'var(--chart-out)';
                packets.push({ p, n, t: 0, inb });
            };
            const frame = (now) => {
                const dt = Math.min(0.05, (now - last) / 1000); last = now;
                const spin = S.ok && !reduce ? 0.05 + (Math.min(100, S.cpu) / 100) * 0.8 : 0;
                for (let o = 0; o < 3; o++) ang[o] += dt * spin * SP[o];
                const hot = S.cpu >= 85 ? 'var(--accent)' : S.cpu >= 60 ? 'var(--warning)' : 'var(--success)';
                const cc = S.ok ? hot : 'var(--text-muted)';
                nodes.forEach((n) => {
                    const a = n.base + ang[n.o];
                    n.x = cx + Math.cos(a) * R[n.o]; n.y = cy + Math.sin(a) * R[n.o] * 0.8;
                    const base = 3.5 + Math.sqrt(Math.max(1, n.s.m)) * 0.5, off = S.ok && n.s.s === 'off';
                    const r = off && !reduce ? base * (1 + 0.35 * Math.abs(Math.sin(now / 260))) : base;
                    n.c.setAttribute('cx', n.x.toFixed(1)); n.c.setAttribute('cy', n.y.toFixed(1)); n.c.setAttribute('r', Math.min(14, r).toFixed(1));
                    n.c.style.fill = color(n.s.s, S.ok); n.c.style.opacity = n.s.s === 'idle' ? 0.55 : 1;
                    n.sp.setAttribute('x1', cx); n.sp.setAttribute('y1', cy); n.sp.setAttribute('x2', n.x.toFixed(1)); n.sp.setAttribute('y2', n.y.toFixed(1));
                    n.sp.style.stroke = off ? 'var(--accent)' : 'var(--border)'; n.sp.style.opacity = off ? 0.7 : 1;
                });
                if (S.ok && !reduce) {
                    acc += dt * Math.min(14, 0.5 + Math.log2(1 + S.rx + S.tx) * 2.2);
                    while (acc > 1) { acc--; spawn(); }
                }
                packets = packets.filter((q) => {
                    q.t += dt * 1.5; const f = q.inb ? q.t : 1 - q.t;
                    q.p.setAttribute('cx', (q.n.x + (cx - q.n.x) * f).toFixed(1)); q.p.setAttribute('cy', (q.n.y + (cy - q.n.y) * f).toFixed(1));
                    if (q.t >= 1 || !S.ok) { q.p.remove(); return false; } return true;
                });
                const w = (now - waveAt) / 1400;
                wave.style.stroke = cc; wave.setAttribute('r', (22 + Math.min(1, w) * 44).toFixed(1));
                wave.style.opacity = !S.ok || reduce || w > 1 ? 0 : (1 - w).toFixed(2);
                core.style.stroke = cc; core.style.fill = 'var(--surface)';
                ic.style.stroke = 'var(--text)'; t2.style.fill = 'var(--text-muted)';
                if (!reduce && !document.hidden) this._raf = requestAnimationFrame(frame);
                else this._raf = null;
            };
            t1.textContent = (el0.dataset.host || 'NonePanel');
            this._o = new MutationObserver(read);
            this._o.observe(el0, { attributes: true, attributeFilter: ['data-state'] });
            this._vis = () => { if (!document.hidden && !this._raf && !reduce) { last = performance.now(); this._raf = requestAnimationFrame(frame); } };
            document.addEventListener('visibilitychange', this._vis);
            read();
            if (!reduce) this._raf = requestAnimationFrame(frame);
        },
        destroy() {
            if (this._raf) cancelAnimationFrame(this._raf);
            if (this._o) this._o.disconnect();
            document.removeEventListener('visibilitychange', this._vis);
        },
    }));

    Alpine.data('npClock', () => ({
        now: '',
        init() {
            const base = new Date(this.$el.dataset.time).getTime(), start = Date.now(), tz = this.$el.dataset.tz;
            const tick = () => { this.now = fmtClock(base + (Date.now() - start), tz); };
            tick();
            this._i = setInterval(tick, 1000);
        },
        destroy() { clearInterval(this._i); },
    }));

    // geri sayım: data-seconds; label: "1 gün 02:03:04" ya da "02:03"
    Alpine.data('npCountdown', () => ({
        left: 0,
        init() {
            this.left = parseInt(this.$el.dataset.seconds, 10) || 0;
            this._i = setInterval(() => { if (this.left > 0) this.left--; }, 1000);
        },
        destroy() { clearInterval(this._i); },
        get mmss() { return Math.floor(this.left / 60) + ':' + pad(this.left % 60); },
        get long() {
            const s = this.left, d = Math.floor(s / 86400), h = Math.floor((s % 86400) / 3600), m = Math.floor((s % 3600) / 60);
            return (d ? d + ' ' + (this.$el.dataset.day || t('day', 'gün')) + ' ' : '') + pad(h) + ':' + pad(m) + ':' + pad(s % 60);
        },
    }));

    // ---- küçük araçlar
    // Kopyalanacak değer kökteki data-value'dan okunur (tıklama anında this.$el düğmedir — 0.1.8 düzeltmesi).
    // Pano API'si yoksa (eski tarayıcı, güvensiz bağlam) gizli metin alanıyla kopyalanır.
    const copyText = (text) => {
        if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
        return new Promise((ok, fail) => {
            const ta = document.createElement('textarea');
            ta.value = text; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0';
            document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy') ? ok() : fail(); } catch (e) { fail(e); } finally { ta.remove(); }
        });
    };
    Alpine.data('npCopyField', () => ({
        done: false, value: '',
        init() { this.value = this.$root.dataset.value || ''; },
        copy() {
            const v = this.$root.dataset.value || this.value;
            copyText(v).then(() => { this.done = true; setTimeout(() => { this.done = false; }, 1600); }).catch(() => {});
        },
    }));

    Alpine.data('npDownload', () => ({
        got: false,
        dl(name, text, type) { download(name, text, type); this.got = true; },
    }));

    // php.ini metin düzenleyici: satır numaraları, Tab, imleç konumu
    Alpine.data('npIniEditor', () => ({
        lines: 1, pos: '1:1',
        get numbers() { return Array.from({ length: this.lines }, (_, i) => i + 1).join('\n'); },
        count() { this.lines = (this.$refs.ta.value.match(/\n/g) || []).length + 1; },
        tab(e) { const el = e.target, s = el.selectionStart; el.setRangeText('    ', s, el.selectionEnd, 'end'); el.dispatchEvent(new Event('input')); },
        caret() { const el = this.$refs.ta, b = el.value.slice(0, el.selectionStart).split('\n'); this.pos = b.length + ':' + (b[b.length - 1].length + 1); },
        syncScroll() { this.$refs.gut.scrollTop = this.$refs.ta.scrollTop; },
    }));

    // e-posta şablonu: değişkeni imleç konumuna ekle
    Alpine.data('npTplEditor', () => ({
        target: 'body',
        insert(v) {
            const el = this.$refs[this.target];
            if (!el) return;
            const s = el.selectionStart ?? el.value.length, e = el.selectionEnd ?? s, ins = '{' + v + '}';
            el.value = el.value.slice(0, s) + ins + el.value.slice(e);
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.focus();
            el.setSelectionRange(s + ins.length, s + ins.length);
        },
    }));

    // web terminali (karar #94)
    Alpine.data('npTerminal', () => ({
        t: null, live: false,
        size() {
            const el = this.$refs.screen;
            return { c: Math.max(40, Math.floor((el.clientWidth - 24) / 7.8)), r: Math.max(10, Math.floor((el.clientHeight - 24) / 17)) };
        },
        connect() { const s = this.size(); this.$wire.connect(s.c, s.r); },
        connectRoot() { const s = this.size(); this.$wire.connectRoot(s.c, s.r); },
        async start(token) {
            this.cleanup();
            const m = await window.npTerminal();
            this.$refs.screen.innerHTML = '';
            this.t = m.open(this.$refs.screen, token, { onOpen: () => { this.live = true; }, onClose: () => { this.live = false; this.$wire.closed(); } });
        },
        cleanup() { if (this.t) { this.t.close(); this.t = null; } },
        stop() { this.cleanup(); this.live = false; this.$wire.closed(); },
        // hazır komut (#117): {hesap} seçili hesapla değiştirilir; bağlı değilse panoya kopyalanır
        insert(el) {
            let cmd = el.dataset.cmd || '';
            const sel = this.$root.querySelector('select[data-np-account]');
            if (sel && sel.value) cmd = cmd.split('{hesap}').join(sel.value);
            if (this.t && this.live) { this.t.paste(cmd); return; }
            if (navigator.clipboard) navigator.clipboard.writeText(cmd).catch(() => {});
            window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'info', message: this.$root.dataset.notLive || '' } }));
        },
    }));

    // dosya yöneticisi: parçalı yükleme (karar #93) — data-url, data-account, data-chunk
    Alpine.data('npUploader', () => ({
        items: [], busy: false, drag: false, overwrite: false, n: 0,
        cfg() { return { url: this.$root.dataset.url, account: this.$root.dataset.account, chunk: parseInt(this.$root.dataset.chunk, 10) }; },
        pick(e) { this.add(e.target.files); e.target.value = ''; },
        drop(e) { this.drag = false; this.add(e.dataTransfer.files); },
        barStyle(it) { return 'width:' + it.pct + '%;background:' + (it.error ? 'var(--accent)' : 'var(--success)'); },
        add(files) {
            for (const f of files) this.items.push({ key: ++this.n, file: f, name: f.name, pct: 0, done: false, error: '' });
            if (!this.busy) this.next();
        },
        async next() {
            const it = this.items.find((i) => !i.done && !i.error);
            if (!it) {
                this.busy = false;
                // yüklenenler arasında arşiv varsa (bu tur, bir kez) açma penceresi
                const arc = this.items.find((i) => i.done && !i.offered && /\.(zip|tar|tar\.gz|tgz)$/i.test(i.name));
                this.items.forEach((i) => { if (i.done) i.offered = true; });
                this.$wire.load().then(() => { if (arc) this.$wire.offerExtract(arc.name); });
                return;
            }
            this.busy = true;
            const cfg = this.cfg(), path = this.$wire.path, f = it.file, csrf = document.querySelector('meta[name=csrf-token]').content;
            let id = null, offset = 0;
            try {
                do {
                    const fd = new FormData();
                    if (id) fd.append('id', id);
                    fd.append('offset', offset); fd.append('total', f.size); fd.append('name', f.name); fd.append('path', path);
                    fd.append('account', cfg.account); fd.append('overwrite', this.overwrite ? 1 : 0);
                    if (f.size) fd.append('chunk', f.slice(offset, offset + cfg.chunk), 'chunk');
                    const r = await fetch(cfg.url, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, credentials: 'same-origin' });
                    let j = {};
                    try { j = await r.json(); } catch (e) {}
                    if (!r.ok || !j.ok) throw new Error(j.message || 'HTTP ' + r.status);
                    id = j.id || id; offset = j.have ?? f.size;
                    it.pct = f.size ? Math.min(100, Math.round((offset / f.size) * 100)) : 100;
                    if (j.done) { it.done = true; it.pct = 100; }
                } while (!it.done);
            } catch (e) { it.error = e.message; }
            this.next();
        },
    }));

    // dosya yöneticisi düzenleyicisi: kaydedilmemiş değişiklik uyarısı
    Alpine.data('npFileEditor', () => ({
        dirty: false, ask: false,
        close() { if (this.dirty) this.ask = true; else this.$wire.closeEditor(); },
        esc() { if (!this.ask) this.close(); },
        discard() { this.ask = false; this.$wire.closeEditor(); },
        save() { this.$wire.save().then(() => { this.dirty = false; }); },
        tab(e) { const el = e.target, s = el.selectionStart; el.setRangeText('\t', s, el.selectionEnd, 'end'); this.dirty = true; el.dispatchEvent(new Event('input')); },
    }));
    // ---- yapay zekâ asistanı (#114): Enter gönderir, Shift+Enter alt satır; kutu içeriğe göre büyür.
    // Sunucu "np-ai-next" yayınlayınca bir sonraki model adımı istenir (her adım ayrı istek: zaman aşımı yok).
    Alpine.data('npChat', () => ({
        open: false,
        init() {
            this.onNext = (e) => { if (!e.detail || !e.detail.id || e.detail.id === this.$wire.$id) setTimeout(() => this.$wire.step(), 50); };
            window.addEventListener('np-ai-next', this.onNext);
            if (this.$el.dataset.next === '1') this.onNext(); // yarıda kalan zincir (sayfa yenilendi)
        },
        destroy() { window.removeEventListener('np-ai-next', this.onNext); },
        key(e) {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
                e.preventDefault();
                const f = e.target.form;
                if (f && e.target.value.trim() !== '') f.requestSubmit();
            }
        },
        grow(e) { const el = e.target; el.style.height = 'auto'; el.style.height = Math.min(el.scrollHeight, 220) + 'px'; },
        // yan panel (her sayfada): aç/kapat, açılınca yazma kutusuna odaklan
        toggle() { this.open = !this.open; if (this.open) this.$nextTick(() => { const t = this.$el.querySelector('textarea'); if (t) t.focus(); }); },
        close() { this.open = false; },
    }));
});
