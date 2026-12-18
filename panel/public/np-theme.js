// Tema yanıp sönmesin diye CSS'ten önce, eşzamanlı çalışır (karar #108: satır içi betik yok, CSP script-src 'self').
// Varsayılan tema Görünüm ayarından gelir: <meta name="np-theme-default">.
(function () {
    var d = document.documentElement, m = document.querySelector('meta[name="np-theme-default"]'), def = (m && m.content) || 'dark';
    try { d.dataset.theme = localStorage.getItem('np-theme') || def; } catch (e) { d.dataset.theme = def; }
    // yan menü daraltılmış mı (yalnızca simgeler) — sayfa açılırken genişleyip daralmasın
    try { if (localStorage.getItem('np-side') === 'mini') d.dataset.side = 'mini'; } catch (e) {}
})();
