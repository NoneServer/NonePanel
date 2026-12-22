// Tema ilk boyamadan önce uygulanır (yanıp sönme olmasın). Panelle aynı anahtar: np-theme
(function () {
  var t = null;
  try { t = localStorage.getItem('np-theme'); } catch (e) {}
  if (t !== 'light' && t !== 'dark') t = window.matchMedia && matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
  document.documentElement.dataset.theme = t;
})();
