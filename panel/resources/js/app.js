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
            const message = response.status >= 500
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
}
document.addEventListener('livewire:navigating', (e) => e.detail?.onSwap?.(npApplyTheme));
document.addEventListener('livewire:navigated', npApplyTheme);

// Web terminali yalnızca gerektiğinde yüklenir (ayrı parça)
window.npTerminal = () => import('./terminal.js');
