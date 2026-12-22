// NonePanel sitesi: tema, menü, kopyalama, ekran sekmeleri, kılavuz araması, içindekiler takibi. Dış kütüphane yok.
(function () {
  var d = document, root = d.documentElement, tr = root.lang === 'tr';

  // tema
  d.querySelectorAll('[data-theme-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var n = root.dataset.theme === 'dark' ? 'light' : 'dark';
      root.dataset.theme = n;
      try { localStorage.setItem('np-theme', n); } catch (e) {}
    });
  });

  // mobil menü
  var mb = d.querySelector('[data-menu]'), nav = d.getElementById('nav');
  if (mb && nav) mb.addEventListener('click', function () {
    var o = nav.classList.toggle('open');
    mb.setAttribute('aria-expanded', o ? 'true' : 'false');
  });

  // kopyalama
  function copy(text, btn) {
    var done = function () {
      btn.classList.add('ok');
      var b = btn.querySelector('b'), old = b && b.textContent;
      if (b) b.textContent = tr ? 'Kopyalandı' : 'Copied';
      setTimeout(function () { btn.classList.remove('ok'); if (b) b.textContent = old; }, 1600);
    };
    if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, function () {});
  }
  d.querySelectorAll('.cmd .cp, .code .cp').forEach(function (b) {
    b.addEventListener('click', function () {
      var c = b.closest('.cmd, .code').querySelector('code');
      copy(c.textContent.replace(/\n$/, ''), b);
    });
  });

  // ekran sekmeleri
  var img = d.querySelector('[data-shot-img]'), url = d.querySelector('[data-shot-url]');
  d.querySelectorAll('[data-shot]').forEach(function (b) {
    b.addEventListener('click', function () {
      d.querySelectorAll('[data-shot]').forEach(function (x) { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
      var s = b.dataset.shot;
      img.style.opacity = '.3';
      var n = new Image();
      n.onload = function () { img.src = n.src; img.style.opacity = '1'; };
      n.src = '/assets/img/shots/' + s + '-' + img.dataset.lang + '.webp';
      if (url) url.textContent = 'https://node1.' + (tr ? 'ornek' : 'example') + '.com:' + (s.indexOf('cust') === 0 ? '4644' : '4643');
    });
  });

  // kılavuz kenar çubuğu: geçerli sayfa, mobilde aç/kapa
  var sn = d.querySelector('.side-nav');
  if (sn) {
    var cur = sn.dataset.current, a = sn.querySelector('a[data-slug="' + cur + '"]');
    if (a) { a.classList.add('on'); a.setAttribute('aria-current', 'page'); setTimeout(function () { a.scrollIntoView({ block: 'center' }); }, 0); }
    var side = d.getElementById('side'), tg = d.createElement('button');
    tg.type = 'button'; tg.className = 'btn sm side-tg'; tg.textContent = tr ? 'Konular' : 'Topics';
    tg.addEventListener('click', function () { side.classList.toggle('open'); });
    if (matchMedia('(max-width: 960px)').matches) side.insertBefore(tg, sn);
  }

  // arama (sayfa başına bir kez yüklenen küçük dizin)
  var idx = null;
  function load(lang) {
    if (idx) return Promise.resolve(idx);
    return fetch('/assets/search-' + lang + '.json').then(function (r) { return r.json(); }).then(function (j) { idx = j; return j; });
  }
  function norm(s) { return s.toLocaleLowerCase(tr ? 'tr' : 'en'); }
  function esc(s) { return s.replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  d.querySelectorAll('[data-search]').forEach(function (inp) {
    var box = inp.closest('label').nextElementSibling, timer;
    inp.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        var q = norm(inp.value.trim());
        if (q.length < 2) { box.hidden = true; return; }
        load(inp.dataset.search).then(function (list) {
          var words = q.split(/\s+/), hits = [];
          list.forEach(function (it) {
            var t = norm(it.t), hay = t + ' ' + norm(it.s) + ' ' + norm(it.x), sc = 0;
            for (var i = 0; i < words.length; i++) { if (hay.indexOf(words[i]) < 0) return; sc += t.indexOf(words[i]) >= 0 ? 10 : 1; }
            hits.push([sc, it]);
          });
          hits.sort(function (a, b) { return b[0] - a[0]; });
          box.innerHTML = hits.length ? hits.slice(0, 12).map(function (h) {
            var it = h[1];
            return '<a href="' + it.u + '"><b>' + esc(it.t) + '</b><span>' + esc(it.p) + ' · ' + esc(it.c) + '</span></a>';
          }).join('') : '<p>' + (tr ? 'Sonuç yok' : 'No results') + '</p>';
          box.hidden = false;
        });
      }, 120);
    });
    inp.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { var f = box.querySelector('a'); if (f) location.href = f.href; }
      if (e.key === 'Escape') { inp.value = ''; box.hidden = true; }
    });
  });
  d.addEventListener('keydown', function (e) {
    if (e.key === '/' && !/input|textarea/i.test(d.activeElement.tagName)) {
      var s = d.querySelector('[data-search]');
      if (s) { e.preventDefault(); s.focus(); }
    }
  });

  // içindekiler: görünen başlığı işaretle
  var toc = d.querySelectorAll('.toc a');
  if (toc.length && 'IntersectionObserver' in window) {
    var map = {};
    toc.forEach(function (a) { map[a.getAttribute('href').slice(1)] = a; });
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (e) {
        if (e.isIntersecting) { toc.forEach(function (a) { a.classList.remove('on'); }); var a = map[e.target.id]; if (a) a.classList.add('on'); }
      });
    }, { rootMargin: '-80px 0px -70% 0px' });
    Object.keys(map).forEach(function (id) { var h = d.getElementById(id); if (h) io.observe(h); });
  }

  // SSS: arama, kategori süzgeci, bağlantıdan açma, bağlantı kopyalama
  var fq = d.getElementById('faqq');
  if (fq) {
    var cat = '', qas = d.querySelectorAll('.qa'), cats = d.querySelectorAll('.qcat'), empty = d.querySelector('.faq-empty');
    var lc = function (s) { return s.toLocaleLowerCase(d.documentElement.lang === 'tr' ? 'tr' : 'en'); };
    var apply = function () {
      var q = lc(fq.value.trim()), any = false;
      cats.forEach(function (c) {
        var shown = 0;
        c.querySelectorAll('.qa').forEach(function (a) {
          var ok = (!cat || c.dataset.cat === cat) && (!q || lc(a.dataset.text).indexOf(q) >= 0);
          a.hidden = !ok; if (ok) shown++;
          if (q && ok) a.open = true;
        });
        c.hidden = shown === 0; if (shown) any = true;
      });
      empty.hidden = any;
    };
    var t;
    fq.addEventListener('input', function () { clearTimeout(t); t = setTimeout(apply, 120); });
    d.querySelectorAll('.chip').forEach(function (b) {
      b.addEventListener('click', function () {
        cat = b.dataset.cat;
        d.querySelectorAll('.chip').forEach(function (x) { x.classList.toggle('on', x === b); });
        apply();
      });
    });
    var openHash = function () {
      var el = location.hash && d.getElementById(decodeURIComponent(location.hash.slice(1)));
      if (el && el.classList.contains('qa')) { el.open = true; setTimeout(function () { el.scrollIntoView({ block: 'start' }); }, 30); }
    };
    openHash(); window.addEventListener('hashchange', openHash);
    d.querySelectorAll('.cplink').forEach(function (b) {
      b.addEventListener('click', function () {
        var id = b.closest('.qa').id, url = location.origin + location.pathname + '#' + id;
        if (history.replaceState) history.replaceState(null, '', '#' + id);
        var sp = b.querySelector('span'), old = sp.textContent;
        var done = function () { b.classList.add('ok'); sp.textContent = b.dataset.copied; setTimeout(function () { b.classList.remove('ok'); sp.textContent = old; }, 1600); };
        if (navigator.clipboard) navigator.clipboard.writeText(url).then(done, function () {}); else done();
      });
    });
  }
})();
