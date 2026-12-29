import './np-alpine.js'; // CSP uyumlu Alpine bileşenleri (karar #108)

// Sunucudan yönlendirme (indirme bağlantısı vb.): $this->dispatch('np-go', url: ...). Yalnızca aynı köken.
window.addEventListener('np-go', (e) => {
    try { const u = new URL(e.detail?.url, location.href); if (u.origin === location.origin) location.href = u.href; } catch (_) {}
});

// JS metinleri <meta name="np-t"> içinde (satır içi betik yok)
try { window.npT = JSON.parse(document.querySelector('meta[name="np-t"]')?.content || '{}'); } catch (e) { window.npT = {}; }

// Tema: localStorage'da tutulur. Yanıp sönmeyi önleyen ilk okuma /np-theme.js'tedir.
window.npTheme = {
    get: () => document.documentElement.dataset.theme || 'dark',
    toggle() {
        const next = this.get() === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = next;
        try { localStorage.setItem('np-theme', next); } catch (e) {}
        return next;
    },
};

// Livewire'ın tarayıcı confirm()/hata penceresi yerine kendi modal ve toast'larımız (karar #44).
// 419 (CSRF/oturum süresi) ve 401 → "oturum doldu" modal'ı; diğer hatalar → tek seferlik toast.
function npGuardLivewire(Livewire) {
    if (window.__npGuarded) return;
    window.__npGuarded = true;
    let expired = false;
    let lastToast = 0;
    Livewire.interceptRequest(({ onError }) => {
        onError(({ response, preventDefault }) => {
            if (response.aborted) return;
            preventDefault();
            if (response.status === 419 || response.status === 401) {
                if (!expired) {
                    expired = true;
                    window.dispatchEvent(new CustomEvent('np-session-expired'));
                }
                return;
            }
            if (expired || Date.now() - lastToast < 30000) return; // 5 sn'lik yenilemede toast yağmasın
            lastToast = Date.now();
            // 502/503/504: panelin PHP-FPM'i ya da nginx yeniden başlıyor (ör. sistem güncellemesi paketleri yeniliyor);
            // kısa sürer ve kendiliğinden geçer — "hata" diye korkutmak yerine bunu söyle.
            const message = [502, 503, 504].includes(response.status)
                ? window.npT.serverBusy
                : response.status >= 500
                ? window.npT.serverError.replace(':status', response.status)
                : (response.ok ? window.npT.emptyResponse : window.npT.requestFailed.replace(':status', response.status));
            window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message } }));
        });
    });
}
if (window.Livewire?.interceptRequest) npGuardLivewire(window.Livewire);
document.addEventListener('livewire:init', () => npGuardLivewire(window.Livewire));

// İşlem göstergesi: kullanıcının başlattığı her istekte üstte ince çubuk (otomatik yenilemelerde değil;
// Livewire tetikleyen öğeye data-loading koyar, düğmedeki dönen gösterge CSS'te). Hızlı yanıtlarda görünmez.
function npProgress(Livewire) {
    if (window.__npProgress || !Livewire?.interceptRequest) return;
    window.__npProgress = true;
    const bar = document.createElement('div');
    bar.className = 'np-topbar';
    bar.setAttribute('aria-hidden', 'true');
    document.body.appendChild(bar);
    let active = 0, timer = null, grow = null, w = 0;
    const show = () => {
        if (!document.querySelector('[data-loading]')) return; // yalnızca kullanıcı işlemleri
        if (!bar.isConnected) document.body.appendChild(bar);
        w = 8; bar.style.width = w + '%'; bar.classList.add('on');
        grow = setInterval(() => { w += (90 - w) * 0.08; bar.style.width = w + '%'; }, 250); // 90'a yaklaşır, bitmeden dolmaz
    };
    const end = () => {
        active = Math.max(0, active - 1);
        if (active) return;
        clearTimeout(timer); clearInterval(grow); timer = grow = null;
        if (bar.classList.contains('on')) {
            bar.style.width = '100%';
            setTimeout(() => { bar.classList.remove('on'); bar.style.width = '0'; }, 250);
        }
    };
    Livewire.interceptRequest(({ onSend, onFinish, onCancel }) => {
        onSend(() => { active++; if (active === 1 && !timer) timer = setTimeout(show, 150); });
        onFinish(end);
        onCancel(end);
    });
}
if (window.Livewire?.interceptRequest) npProgress(window.Livewire);
document.addEventListener('livewire:init', () => npProgress(window.Livewire));

// wire:navigate sayfa geçişinde yeni sayfanın <html data-theme="dark"> değeri mevcudun yerine geçer ve
// <head>'deki tema betiği yeniden çalışmaz: seçilen temayı her geçişte (görüntü değişmeden önce) yeniden uygula.
function npApplyTheme() {
    const def = document.querySelector('meta[name="np-theme-default"]')?.content || 'dark';
    try { document.documentElement.dataset.theme = localStorage.getItem('np-theme') || def; } catch (e) {}
    try {
        if (localStorage.getItem('np-side') === 'mini') document.documentElement.dataset.side = 'mini';
        else delete document.documentElement.dataset.side;
    } catch (e) {}
}
document.addEventListener('livewire:navigating', (e) => e.detail?.onSwap?.(npApplyTheme));
document.addEventListener('livewire:navigated', npApplyTheme);

// Web terminali yalnızca gerektiğinde yüklenir (ayrı parça)
window.npTerminal = () => import('./terminal.js');

// ---- Yan menü (#117): sayfa değişince (wire:navigate) kaydırma konumu korunur ve etkin öğe her zaman görünür
// alanda olur (alttaki bir sayfaya gidince menü başa dönüp etkin öğe görünmez kalıyordu — kullanıcı bildirdi).
function npSide() { return document.querySelector('aside[data-np-side]'); }
function npSideReveal(restore) {
    const side = npSide();
    if (!side) return;
    if (restore) {
        try { const y = parseInt(sessionStorage.getItem('np-side-y') || '', 10); if (!isNaN(y)) side.scrollTop = y; } catch (_) {}
    }
    const a = side.querySelector('a.is-active');
    if (!a) return;
    const s = side.getBoundingClientRect(), r = a.getBoundingClientRect();
    if (r.top < s.top + 8 || r.bottom > s.bottom - 8) {
        side.scrollTop += (r.top - s.top) - (side.clientHeight / 2) + (r.height / 2);
    }
}
document.addEventListener('livewire:navigating', () => {
    const side = npSide();
    try { if (side) sessionStorage.setItem('np-side-y', String(side.scrollTop)); } catch (_) {}
});
// açılır alt menü (x-collapse) yerleşince ölç
document.addEventListener('livewire:navigated', () => requestAnimationFrame(() => setTimeout(() => {
    npSideReveal(true);
    // kılavuzun konu listesi (#118): açık konu görünür alanda olsun
    const nav = document.querySelector('nav[data-np-doc-nav]'), cur = nav && nav.querySelector('a[aria-current="page"]');
    if (nav && cur && nav.scrollHeight > nav.clientHeight) nav.scrollTop = cur.offsetTop - nav.clientHeight / 2;
}, 60)));

// makbuz sayfası (0.1.7): "Yazdır / PDF kaydet" (CSP: satır içi betik yok)
document.addEventListener('click', (e) => { if (e.target.closest && e.target.closest('[data-np-print]')) window.print(); });
