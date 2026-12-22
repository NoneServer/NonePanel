#!/usr/bin/env python3
"""NonePanel tanıtım + kılavuz sitesi (GitHub Pages: nonepanel.noneserver.com).

Kaynaklar:
  panel/resources/docs/<tr|en>/<root|user>/*.md   panel içi kullanım kılavuzu (tek kaynak)
  docs/KURULUM.md, docs/INSTALL.md                   kurulum belgesi
  tools/site/landing.json                            ana sayfa metinleri (tr/en)
  tools/site/faq.json                                sık sorulanlar ve sorun giderme (tr/en)
Çıktı: site/ (index.html, en/, kurulum/, kilavuz/, assets/, sitemap.xml …).
install.sh, release/ ve CNAME'e dokunmaz.

Kullanım: python3 tools/site_build.py
"""
import html
import json
import os
import re
import shutil
import sys

import markdown

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
SITE = os.path.join(ROOT, 'site')
DOCS = os.path.join(ROOT, 'panel', 'resources', 'docs')
BASE_URL = 'https://nonepanel.noneserver.com'
GITHUB = 'https://github.com/NoneServer/NonePanel'

# URL düzeni (dil, panel) → kök yol
GUIDE = {
    ('tr', 'root'): '/kilavuz/root/', ('tr', 'user'): '/kilavuz/musteri/',
    ('en', 'root'): '/en/guide/root/', ('en', 'user'): '/en/guide/customer/',
}
HOME = {'tr': '/', 'en': '/en/'}
INSTALL = {'tr': '/kurulum/', 'en': '/en/install/'}
GUIDE_HOME = {'tr': '/kilavuz/', 'en': '/en/guide/'}
FAQ = {'tr': '/sss/', 'en': '/en/faq/'}

T = {
    'tr': {
        'features': 'Özellikler', 'install': 'Kurulum', 'guide': 'Kılavuz', 'faq': 'SSS', 'root_panel': 'Root (yönetici) paneli',
        'user_panel': 'Müşteri paneli', 'search': 'Kılavuzda ara…', 'on_this_page': 'Bu sayfada', 'prev': 'Önceki',
        'next': 'Sonraki', 'theme': 'Temayı değiştir', 'menu': 'Menü', 'copy': 'Kopyala', 'copied': 'Kopyalandı',
        'edit': 'Bu sayfayı GitHub\'da gör', 'no_results': 'Sonuç yok', 'footer': 'Güvenli, izolasyon odaklı hosting kontrol paneli.',
        'license': 'AGPL-3.0 lisanslı açık kaynak', 'guide_title': 'Kullanım kılavuzu',
        'guide_lead': 'Panelin her sayfası ve menüsü, adım adım. Aynı metinler panelin içinde de "Yardım" ve her sayfadaki ? düğmesiyle açılır.',
        'root_lead': 'Sunucu yöneticisi için: hesaplar, paketler, alan adları, DNS, e-posta, güvenlik, yedekleme ve sunucu ayarları.',
        'user_lead': 'Hosting müşterisi için: siteler, SSL, veritabanları, e-posta, dosyalar, yedekler ve uygulamalar.',
        'topics': 'konu', 'skip': 'İçeriğe geç', 'lang_name': 'Türkçe', 'other_lang': 'EN',
        'notfound_title': 'Sayfa bulunamadı', 'notfound_text': 'Aradığın sayfa taşınmış ya da hiç var olmamış olabilir.',
        'back_home': 'Ana sayfa',
    },
    'en': {
        'features': 'Features', 'install': 'Install', 'guide': 'Guide', 'faq': 'FAQ', 'root_panel': 'Root (admin) panel',
        'user_panel': 'Customer panel', 'search': 'Search the guide…', 'on_this_page': 'On this page', 'prev': 'Previous',
        'next': 'Next', 'theme': 'Toggle theme', 'menu': 'Menu', 'copy': 'Copy', 'copied': 'Copied',
        'edit': 'View this page on GitHub', 'no_results': 'No results', 'footer': 'A secure, isolation-first hosting control panel.',
        'license': 'Open source under AGPL-3.0', 'guide_title': 'User guide',
        'guide_lead': 'Every page and menu of the panel, step by step. The same text is built into the panel under "Help" and the ? button on each page.',
        'root_lead': 'For the server administrator: accounts, packages, domains, DNS, email, security, backups and server settings.',
        'user_lead': 'For the hosting customer: sites, SSL, databases, email, files, backups and apps.',
        'topics': 'topics', 'skip': 'Skip to content', 'lang_name': 'English', 'other_lang': 'TR',
        'notfound_title': 'Page not found', 'notfound_text': 'The page you are looking for may have moved or never existed.',
        'back_home': 'Home',
    },
}

ICONS = {
    'shield': '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
    'box': '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
    'globe': '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/>',
    'lock': '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
    'mail': '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
    'db': '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14c0 1.7 4 3 9 3s9-1.3 9-3V5M3 12c0 1.7 4 3 9 3s9-1.3 9-3"/>',
    'code': '<path d="m16 18 6-6-6-6M8 6l-6 6 6 6"/>',
    'cloud': '<path d="M17.5 19H9a7 7 0 1 1 6.7-9h1.8a4.5 4.5 0 0 1 0 9z"/>',
    'spark': '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M5.6 5.6l2.8 2.8M15.6 15.6l2.8 2.8M5.6 18.4l2.8-2.8M15.6 8.4l2.8-2.8"/>',
    'refresh': '<path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/>',
    'terminal': '<path d="m4 17 6-6-6-6M12 19h8"/>',
    'activity': '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
    'users': '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>',
    'key': '<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6M15.5 7.5l3 3L22 7l-3-3"/>',
    'move': '<path d="M5 12h14M12 5l7 7-7 7"/>',
    'languages': '<path d="m5 8 6 6M4 14l6-6 2-3M2 5h12M7 2h1M22 22l-5-10-5 10M14 18h6"/>',
    'copy': '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
    'sun': '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
    'moon': '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9z"/>',
    'menu': '<path d="M4 6h16M4 12h16M4 18h16"/>',
    'search': '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
    'github': '<path d="M9 19c-5 1.5-5-2.5-7-3m14 6v-3.9a3.4 3.4 0 0 0-1-2.6c3.1-.4 6.4-1.5 6.4-7A5.4 5.4 0 0 0 20 4.8 5 5 0 0 0 19.9 1S18.7.6 16 2.5a13.4 13.4 0 0 0-7 0C6.3.6 5.1 1 5.1 1A5 5 0 0 0 5 4.8a5.4 5.4 0 0 0-1.5 3.7c0 5.4 3.3 6.6 6.4 7a3.4 3.4 0 0 0-.9 2.6V22"/>',
    'check': '<path d="M20 6 9 17l-5-5"/>',
    'arrow': '<path d="M5 12h14M13 5l7 7-7 7"/>',
    'book': '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5v14z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/>',
}


def icon(name, size=20):
    return (f'<svg class="i" width="{size}" height="{size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
            f'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{ICONS[name]}</svg>')


LOGO = ('<svg width="34" height="34" viewBox="0 0 64 64" aria-hidden="true"><rect width="64" height="64" rx="16" fill="#14121F"/>'
        '<circle cx="32" cy="32" r="17" fill="none" stroke="#F0353D" stroke-width="7"/>'
        '<rect x="25" y="27" width="14" height="3.5" rx="1.75" fill="#fff"/><rect x="25" y="34" width="9" height="3.5" rx="1.75" fill="#fff" opacity=".6"/></svg>')
WORDMARK = '<span class="wm">n<b>O</b>ne<span>panel</span></span>'

# ---------------------------------------------------------------- markdown


def parse_doc(path):
    raw = open(path, encoding='utf-8').read()
    meta = {'title': '', 'section': '', 'order': 999, 'summary': '', 'routes': ''}
    body = raw
    m = re.match(r'^---\r?\n(.*?)\r?\n---\r?\n?(.*)$', raw, re.S)
    if m:
        body = m.group(2)
        for line in m.group(1).splitlines():
            if ':' in line:
                k, v = line.split(':', 1)
                meta[k.strip()] = v.strip()
    meta['order'] = int(meta.get('order') or 999)
    meta['body'] = body.strip()
    return meta


def escape_angles(md):
    """Kod dışındaki <ad> gibi yer tutucular HTML etiketi sanılmasın (panel de html_input=strip ile işler)."""
    out, fence = [], False
    for line in md.split('\n'):
        if line.lstrip().startswith('```'):
            fence = not fence
            out.append(line)
            continue
        if fence:
            out.append(line)
            continue
        # panel CommonMark'la işler: iç içe liste 2-3 boşlukla girintili olabilir; Python-Markdown 4 ister
        m = re.match(r'^( +)(\S.*)$', line)
        if m:
            n = len(m.group(1))
            line = ' ' * (4 if n < 4 else n) + m.group(2)
        parts = re.split(r'(`[^`]*`)', line)
        out.append(''.join(p if p.startswith('`') else p.replace('<', '&lt;') for p in parts))
    return '\n'.join(out)


def slugify(s):
    s = s.lower()
    for a, b in zip('çğıöşüâîû', 'cgiosuaiu'):
        s = s.replace(a, b)
    s = re.sub(r'[^a-z0-9]+', '-', s).strip('-')
    return s or 'b'


def render_md(md, link):
    """link(hedef) → yeni hedef ya da None (dokunma)"""
    def fix(m):
        text, target = m.group(1), m.group(2)
        new = link(target)
        return f'[{text}]({new})' if new else m.group(0)
    md = re.sub(r'\[([^\]]+)\]\(([^)\s]+)\)', fix, escape_angles(md))
    conv = markdown.Markdown(extensions=['tables', 'fenced_code', 'sane_lists', 'toc'],
                             extension_configs={'toc': {'slugify': lambda v, sep: slugify(v), 'toc_depth': '2-3'}})
    out = conv.convert(md)
    toc = [(t['level'], t['id'], html.unescape(t['name'])) for t in flat_toc(conv.toc_tokens)]
    # dış bağlantılar yeni sekmede, tablolar kaydırılabilir kapta, kod blokları kopyalanabilir
    out = re.sub(r'<a href="(https?://[^"]+)"', r'<a href="\1" target="_blank" rel="noopener"', out)
    out = out.replace('<table>', '<div class="tbl"><table>').replace('</table>', '</table></div>')
    out = out.replace('<pre><code', '<div class="code"><button class="cp" type="button" aria-label="copy">' + icon('copy', 16) + '</button><pre><code').replace('</code></pre>', '</code></pre></div>')
    out = re.sub(r'<blockquote>', '<blockquote class="note">', out)
    return out, toc


def flat_toc(tokens):
    for t in tokens:
        yield t
        yield from flat_toc(t.get('children', []))


def plain(md):
    s = re.sub(r'```.*?```', ' ', md, flags=re.S)
    s = re.sub(r'\[([^\]]+)\]\([^)]*\)', r'\1', s)
    s = re.sub(r'[#*_`>|]', ' ', s)
    return re.sub(r'\s+', ' ', s).strip()

# ---------------------------------------------------------------- şablon


def head(lang, title, desc, path, alt=None, extra=''):
    canon = BASE_URL + path
    alts = ''
    if alt:
        other = 'en' if lang == 'tr' else 'tr'
        alts = (f'<link rel="alternate" hreflang="{lang}" href="{canon}">'
                f'<link rel="alternate" hreflang="{other}" href="{BASE_URL + alt}">')
    return f'''<!doctype html>
<html lang="{lang}" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{html.escape(title)}</title>
<meta name="description" content="{html.escape(desc)}">
<link rel="canonical" href="{canon}">{alts}
<meta property="og:type" content="website"><meta property="og:title" content="{html.escape(title)}">
<meta property="og:description" content="{html.escape(desc)}"><meta property="og:url" content="{canon}">
<meta property="og:image" content="{BASE_URL}/assets/img/og.png"><meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#0E0D16">
<link rel="icon" href="/assets/img/logo.svg" type="image/svg+xml">
<link rel="preload" href="/assets/fonts/plus-jakarta-sans-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/assets/site.css?v={VER}">
<script src="/assets/theme.js?v={VER}"></script>{extra}
</head>
'''


def header(lang, active, alt):
    t = T[lang]
    nav = [('features', HOME[lang] + '#ozellikler' if lang == 'tr' else HOME[lang] + '#features'),
           ('install', INSTALL[lang]), ('guide', GUIDE_HOME[lang]), ('faq', FAQ[lang])]
    cur = ' aria-current="page"'
    links = ''.join(f'<a href="{u}"{cur if k == active else ""}>{t[k]}</a>' for k, u in nav)
    return f'''<body>
<a class="skip" href="#main">{t['skip']}</a>
<div class="bg-grid" aria-hidden="true"></div>
<header class="top">
  <div class="wrap top-in">
    <a class="brand" href="{HOME[lang]}" aria-label="NonePanel">{LOGO}{WORDMARK}</a>
    <nav class="nav" id="nav">{links}<a href="{GITHUB}" target="_blank" rel="noopener" class="gh">{icon('github', 18)}<span>GitHub</span></a></nav>
    <div class="tools">
      <a class="btn ghost sm" href="{alt or HOME['en' if lang == 'tr' else 'tr']}" hreflang="{'en' if lang == 'tr' else 'tr'}">{t['other_lang']}</a>
      <button class="btn ghost sm ic" type="button" data-theme-toggle aria-label="{t['theme']}">{icon('sun', 18)}{icon('moon', 18)}</button>
      <button class="btn ghost sm ic menu-btn" type="button" data-menu aria-label="{t['menu']}" aria-controls="nav" aria-expanded="false">{icon('menu', 18)}</button>
    </div>
  </div>
</header>
'''


def footer(lang):
    t = T[lang]
    return f'''<footer class="foot">
  <div class="wrap foot-in">
    <div><a class="brand" href="{HOME[lang]}">{LOGO}{WORDMARK}</a><p>{t['footer']}</p></div>
    <nav>
      <a href="{INSTALL[lang]}">{t['install']}</a><a href="{GUIDE_HOME[lang]}">{t['guide']}</a><a href="{FAQ[lang]}">{t['faq']}</a>
      <a href="{GITHUB}" target="_blank" rel="noopener">GitHub</a><a href="https://noneserver.com" target="_blank" rel="noopener">noneserver.com</a>
    </nav>
    <p class="small">{t['license']} · © NoneServer</p>
  </div>
</footer>
<script src="/assets/site.js?v={VER}" defer></script>
</body>
</html>
'''


def write(path, content):
    full = os.path.join(SITE, path.strip('/'), 'index.html') if not path.endswith('.html') else os.path.join(SITE, path.lstrip('/'))
    os.makedirs(os.path.dirname(full), exist_ok=True)
    with open(full, 'w', encoding='utf-8') as f:
        f.write(content)
    PAGES.append(path)

# ---------------------------------------------------------------- kılavuz


def load_docs():
    docs = {}
    for lang in ('tr', 'en'):
        for panel in ('root', 'user'):
            items = {}
            for l in ('tr', lang):  # eksik çeviri Türkçe kalır (panelle aynı)
                d = os.path.join(DOCS, l, panel)
                for f in sorted(os.listdir(d)) if os.path.isdir(d) else []:
                    if f.endswith('.md'):
                        meta = parse_doc(os.path.join(d, f))
                        meta['slug'] = f[:-3]
                        meta['lang'] = l
                        items[meta['slug']] = meta
            docs[(lang, panel)] = sorted(items.values(), key=lambda x: (x['order'], x['title']))
    return docs


def sections(items):
    out = []
    for d in items:
        if not out or out[-1][0] != d['section']:
            out.append((d['section'], []))
        out[-1][1].append(d)
    return out


def doc_link_fixer(lang, panel, slugs):
    base = GUIDE[(lang, panel)]

    def link(target):
        if re.match(r'^(https?:|mailto:|#)', target):
            return None
        slug, _, frag = target.partition('#')
        if slug in slugs:
            return base + slug + '/' + ('#' + frag if frag else '')
        return None
    return link


def build_guide(docs):
    index = {'tr': [], 'en': []}
    for (lang, panel), items in docs.items():
        t = T[lang]
        other = 'en' if lang == 'tr' else 'tr'
        slugs = {d['slug'] for d in items}
        other_slugs = {d['slug'] for d in docs[(other, panel)]}
        secs = sections(items)
        panel_name = t['root_panel'] if panel == 'root' else t['user_panel']
        side = [f'<div class="side-switch"><a href="{GUIDE[(lang, "root")]}"{" class=on" if panel == "root" else ""}>{t["root_panel"].split(" (")[0]}</a>'
                f'<a href="{GUIDE[(lang, "user")]}"{" class=on" if panel == "user" else ""}>{t["user_panel"].split(" ")[0]}</a></div>']
        for name, ds in secs:
            side.append(f'<div class="side-sec"><div class="side-h">{html.escape(name)}</div>')
            for d in ds:
                side.append(f'<a href="{GUIDE[(lang, panel)]}{d["slug"]}/" data-slug="{d["slug"]}">{html.escape(d["title"])}</a>')
            side.append('</div>')
        side_html = ''.join(side)
        for i, d in enumerate(items):
            body, toc = render_md(d['body'], doc_link_fixer(lang, panel, slugs))
            path = GUIDE[(lang, panel)] + d['slug'] + '/'
            alt = GUIDE[(other, panel)] + d['slug'] + '/' if d['slug'] in other_slugs else GUIDE_HOME[other]
            prev_d, next_d = (items[i - 1] if i else None), (items[i + 1] if i + 1 < len(items) else None)
            pn = '<nav class="pn">'
            pn += (f'<a class="prev" href="{GUIDE[(lang, panel)]}{prev_d["slug"]}/"><small>{t["prev"]}</small>{html.escape(prev_d["title"])}</a>' if prev_d else '<span></span>')
            pn += (f'<a class="next" href="{GUIDE[(lang, panel)]}{next_d["slug"]}/"><small>{t["next"]}</small>{html.escape(next_d["title"])}</a>' if next_d else '<span></span>')
            pn += '</nav>'
            toc_html = ''
            if len(toc) > 1:
                toc_html = f'<aside class="toc"><div class="side-h">{t["on_this_page"]}</div>' + ''.join(
                    f'<a href="#{tid}" class="l{lvl}">{html.escape(name)}</a>' for lvl, tid, name in toc) + '</aside>'
            src = f'{GITHUB}/blob/main/panel/resources/docs/{d["lang"]}/{panel}/{d["slug"]}.md'
            page = head(lang, f'{d["title"]} · {panel_name} · NonePanel', d['summary'] or d['title'], path, alt) + header(lang, 'guide', alt)
            page += f'''<div class="wrap docs">
  <aside class="side" id="side"><label class="search">{icon('search', 16)}<input type="search" placeholder="{t['search']}" data-search="{lang}" aria-label="{t['search']}"></label><div class="results" hidden></div><nav class="side-nav" data-current="{d['slug']}">{side_html}</nav></aside>
  <main id="main" class="doc">
    <div class="crumb"><a href="{GUIDE_HOME[lang]}">{t['guide']}</a> / <a href="{GUIDE[(lang, panel)]}">{panel_name}</a> / {html.escape(d['section'])}</div>
    <h1>{html.escape(d['title'])}</h1>
    {f'<p class="lead">{html.escape(d["summary"])}</p>' if d['summary'] else ''}
    <article class="md">{body}</article>
    <p class="src"><a href="{src}" target="_blank" rel="noopener">{icon('github', 15)}{t['edit']}</a></p>
    {pn}
  </main>
  {toc_html}
</div>
''' + footer(lang)
            write(path, page)
            index[lang].append({'u': path, 't': d['title'], 's': d['summary'], 'p': panel_name, 'c': d['section'], 'x': plain(d['body'])[:4000]})
        # panel giriş sayfası
        path = GUIDE[(lang, panel)]
        alt = GUIDE[(other, panel)]
        cards = ''.join(
            f'<section class="gsec"><h2>{html.escape(name)}</h2><div class="gcards">' + ''.join(
                f'<a class="gcard" href="{path}{d["slug"]}/"><b>{html.escape(d["title"])}</b><span>{html.escape(d["summary"])}</span></a>' for d in ds) + '</div></section>'
            for name, ds in secs)
        page = head(lang, f'{panel_name} · {t["guide_title"]} · NonePanel', t['root_lead' if panel == 'root' else 'user_lead'], path, alt) + header(lang, 'guide', alt)
        page += f'''<main id="main" class="wrap gidx">
  <div class="crumb"><a href="{GUIDE_HOME[lang]}">{t['guide']}</a> / {panel_name}</div>
  <h1>{panel_name}</h1><p class="lead">{t['root_lead' if panel == 'root' else 'user_lead']}</p>
  <label class="search big">{icon('search', 18)}<input type="search" placeholder="{t['search']}" data-search="{lang}" aria-label="{t['search']}"></label><div class="results" hidden></div>
  {cards}
</main>
''' + footer(lang)
        write(path, page)
    # kılavuz ana sayfası
    for lang in ('tr', 'en'):
        t = T[lang]
        other = 'en' if lang == 'tr' else 'tr'
        n_root, n_user = len(docs[(lang, 'root')]), len(docs[(lang, 'user')])
        page = head(lang, f'{t["guide_title"]} · NonePanel', t['guide_lead'], GUIDE_HOME[lang], GUIDE_HOME[other]) + header(lang, 'guide', GUIDE_HOME[other])
        page += f'''<main id="main" class="wrap gidx">
  <h1>{t['guide_title']}</h1><p class="lead">{t['guide_lead']}</p>
  <label class="search big">{icon('search', 18)}<input type="search" placeholder="{t['search']}" data-search="{lang}" aria-label="{t['search']}"></label><div class="results" hidden></div>
  <div class="two">
    <a class="pcard" href="{GUIDE[(lang, 'root')]}"><span class="pi">{icon('shield', 22)}</span><b>{t['root_panel']}</b><span>{t['root_lead']}</span><em>{n_root} {t['topics']} {icon('arrow', 16)}</em></a>
    <a class="pcard" href="{GUIDE[(lang, 'user')]}"><span class="pi">{icon('users', 22)}</span><b>{t['user_panel']}</b><span>{t['user_lead']}</span><em>{n_user} {t['topics']} {icon('arrow', 16)}</em></a>
  </div>
  <a class="pcard wide" href="{INSTALL[lang]}"><span class="pi">{icon('terminal', 22)}</span><b>{t['install']}</b><span>{'Gereksinimler, portlar, kurulum komutu, ilk ayarlar ve sorun giderme.' if lang == 'tr' else 'Requirements, ports, the install command, first steps and troubleshooting.'}</span><em>{icon('arrow', 16)}</em></a>
</main>
''' + footer(lang)
        write(GUIDE_HOME[lang], page)
        os.makedirs(os.path.join(SITE, 'assets'), exist_ok=True)
        with open(os.path.join(SITE, 'assets', f'search-{lang}.json'), 'w', encoding='utf-8') as f:
            json.dump(index[lang], f, ensure_ascii=False, separators=(',', ':'))

# ---------------------------------------------------------------- kurulum


def build_install():
    for lang, src in (('tr', 'KURULUM.md'), ('en', 'INSTALL.md')):
        t = T[lang]
        other = 'en' if lang == 'tr' else 'tr'
        raw = open(os.path.join(ROOT, 'docs', src), encoding='utf-8').read()
        title = re.match(r'#\s*(.+)', raw).group(1).strip()
        raw = re.sub(r'^#\s*.+\n', '', raw, count=1)
        raw = re.sub(r'^(English|Türkçe): \[[^\]]+\]\([^)]+\)\s*\n', '', raw, flags=re.M)

        def link(target):
            if target in ('INSTALL.md', 'KURULUM.md'):
                return INSTALL['en' if target == 'INSTALL.md' else 'tr']
            if target.endswith('.md') or target.startswith('../'):
                return f'{GITHUB}/blob/main/' + os.path.normpath(os.path.join('docs', target))
            return None
        body, toc = render_md(raw, link)
        toc_html = f'<aside class="toc"><div class="side-h">{t["on_this_page"]}</div>' + ''.join(
            f'<a href="#{tid}" class="l{lvl}">{html.escape(name)}</a>' for lvl, tid, name in toc) + '</aside>'
        desc = ('AlmaLinux 10 üzerine NonePanel kurulumu: gereksinimler, portlar, tek komutla kurulum, ilk ayarlar ve sorun giderme.'
                if lang == 'tr' else 'Installing NonePanel on AlmaLinux 10: requirements, ports, one-command install, first steps and troubleshooting.')
        page = head(lang, f'{title} · NonePanel', desc, INSTALL[lang], INSTALL[other]) + header(lang, 'install', INSTALL[other])
        page += f'''<div class="wrap docs nosidebar">
  <main id="main" class="doc">
    <h1>{html.escape(title)}</h1>
    <article class="md">{body}</article>
  </main>
  {toc_html}
</div>
''' + footer(lang)
        write(INSTALL[lang], page)

# ---------------------------------------------------------------- sss / sorun giderme


def build_faq():
    data = json.load(open(os.path.join(ROOT, 'tools', 'site', 'faq.json'), encoding='utf-8'))
    for lang in ('tr', 'en'):
        c, other = data[lang], ('en' if lang == 'tr' else 'tr')
        total = sum(len(k['items']) for k in c['cats'])
        chips = f'<button type="button" class="chip on" data-cat="">{html.escape(c["all"])} <b>{total}</b></button>' + ''.join(
            f'<button type="button" class="chip" data-cat="{k["id"]}">{icon(k["icon"], 16)}{html.escape(k["title"])} <b>{len(k["items"])}</b></button>'
            for k in c['cats'])
        blocks = ''
        for k in c['cats']:
            items = ''
            for it in k['items']:
                body, _ = render_md(it['a'], lambda target: None)
                fixed = (f'<span class="fx" title="{html.escape(c["fixed_in"])}">{icon("check", 14)}{html.escape(it["fixed"])}</span>'
                         if it.get('fixed') else '')
                items += f'''<details class="qa" id="{it['id']}" data-text="{html.escape((it['q'] + ' ' + it['a']).lower())}">
  <summary><span class="qi">{icon(k['icon'], 18)}</span><span class="qt">{html.escape(it['q'])}</span>{fixed}<span class="chev" aria-hidden="true"></span></summary>
  <div class="ans"><div class="ans-h">{icon('check', 16)}{html.escape(c['solved'])}</div><div class="md">{body}</div>
  <button type="button" class="btn ghost sm cplink" data-copied="{html.escape(c['copied'])}">{icon('copy', 15)}<span>{html.escape(c['copy_link'])}</span></button></div>
</details>
'''
            blocks += f'''<section class="qcat" data-cat="{k['id']}" id="k-{k['id']}">
  <h2>{icon(k['icon'], 20)}{html.escape(k['title'])}<small>{len(k['items'])} {html.escape(c['count'])}</small></h2>
  {items}</section>
'''
        page = head(lang, f'{c["title"]} · NonePanel', c['lead'], FAQ[lang], FAQ[other]) + header(lang, 'faq', FAQ[other])
        page += f'''<main id="main" class="wrap faqp">
  <div class="faq-hero">
    <h1>{html.escape(c['title'])}</h1>
    <p class="lead">{html.escape(c['lead'])}</p>
    <label class="faq-search">{icon('search', 18)}<input type="search" id="faqq" placeholder="{html.escape(c['search'])}" autocomplete="off" spellcheck="false" aria-label="{html.escape(c['search'])}"></label>
    <div class="chips" role="toolbar">{chips}</div>
  </div>
  <div class="faq-list">{blocks}<p class="faq-empty" hidden>{html.escape(c['empty'])}</p></div>
  <aside class="faq-ask">
    <h2>{html.escape(c['ask_h'])}</h2><p>{html.escape(c['ask_p'])}</p>
    <a class="btn primary" href="{GITHUB}/issues/new" target="_blank" rel="noopener">{icon('github', 18)}{html.escape(c['ask_btn'])}</a>
  </aside>
</main>
''' + footer(lang)
        write(FAQ[lang], page)

# ---------------------------------------------------------------- ana sayfa


def build_landing():
    L = json.load(open(os.path.join(ROOT, 'tools', 'site', 'landing.json'), encoding='utf-8'))
    for lang in ('tr', 'en'):
        c = L[lang]
        t = T[lang]
        other = 'en' if lang == 'tr' else 'tr'
        cmd = 'cd /usr/local/src\ncurl -fsSLO https://nonepanel.noneserver.com/install.sh\nsh install.sh'
        stack = ''.join(f'<span>{html.escape(s)}</span>' for s in c['stack'])
        iso = ''.join(f'<li>{icon("check", 18)}<div><b>{html.escape(a)}</b><span>{html.escape(b)}</span></div></li>' for a, b in c['iso_items'])
        feats = ''.join(f'<article class="fcard"><span class="fi">{icon(ic, 20)}</span><h3>{html.escape(h)}</h3><p>{html.escape(p)}</p></article>' for ic, h, p in c['features'])
        tabs = ''.join(f'<button type="button" role="tab" aria-selected="{"true" if i == 0 else "false"}" data-shot="{s}">{html.escape(n)}</button>' for i, (s, n) in enumerate(c['shots']))
        first = c['shots'][0][0]
        ai = ''.join(f'<li>{icon("check", 18)}<span>{html.escape(x)}</span></li>' for x in c['ai_items'])
        faq = ''.join(f'<details><summary>{html.escape(q)}</summary><p>{a}</p></details>' for q, a in c['faq'])
        req = ''.join(f'<li><b>{html.escape(a)}</b><span>{html.escape(b)}</span></li>' for a, b in c['req'])
        sec_id = 'ozellikler' if lang == 'tr' else 'features'
        page = head(lang, c['title'], c['desc'], HOME[lang], HOME[other]) + header(lang, None, HOME[other])
        page += f'''<main id="main">
<section class="hero">
  <div class="glow g1"></div><div class="glow g2"></div>
  <div class="wrap hero-in">
    <div class="hero-txt">
      <span class="pill">{html.escape(c['badge'])}</span>
      <h1>{c['h1']}</h1>
      <p class="sub">{html.escape(c['sub'])}</p>
      <div class="cmd" data-copy-box><div class="cmd-h"><span></span><span></span><span></span><em>root@sunucu</em><button type="button" class="cp" aria-label="{t['copy']}">{icon('copy', 15)}<b>{t['copy']}</b></button></div><pre><code>{html.escape(cmd)}</code></pre></div>
      <div class="cta"><a class="btn primary" href="{INSTALL[lang]}">{t['install']} {icon('arrow', 18)}</a><a class="btn ghost" href="{GUIDE_HOME[lang]}">{icon('book', 18)}{t['guide']}</a></div>
    </div>
    <div class="hero-shot"><div class="frame"><div class="frame-h"><span></span><span></span><span></span><em>https://node1.ornek.com:4643</em></div>
      <img src="/assets/img/shots/root-dashboard-{lang}.webp" width="1440" height="900" alt="{html.escape(c['hero_alt'])}" fetchpriority="high"></div></div>
  </div>
  <div class="wrap stack">{stack}</div>
</section>

<section class="sec iso">
  <div class="wrap two-col">
    <div><span class="kicker">{html.escape(c['iso_kicker'])}</span><h2>{html.escape(c['iso_h'])}</h2><p class="lead">{html.escape(c['iso_p'])}</p></div>
    <ul class="checks">{iso}</ul>
  </div>
</section>

<section class="sec" id="{sec_id}">
  <div class="wrap"><span class="kicker">{t['features']}</span><h2>{html.escape(c['feat_h'])}</h2><p class="lead narrow">{html.escape(c['feat_p'])}</p>
  <div class="fgrid">{feats}</div></div>
</section>

<section class="sec shots">
  <div class="wrap"><span class="kicker">{html.escape(c['shots_kicker'])}</span><h2>{html.escape(c['shots_h'])}</h2>
    <div class="tabs" role="tablist">{tabs}</div>
    <div class="frame big"><div class="frame-h"><span></span><span></span><span></span><em data-shot-url>https://node1.ornek.com:4643</em></div>
      <img data-shot-img data-lang="{lang}" src="/assets/img/shots/{first}-{lang}.webp" width="1440" height="900" alt="" loading="lazy"></div>
  </div>
</section>

<section class="sec ai">
  <div class="wrap two-col">
    <div><span class="kicker">{html.escape(c['ai_kicker'])}</span><h2>{html.escape(c['ai_h'])}</h2><p class="lead">{html.escape(c['ai_p'])}</p><ul class="checks small">{ai}</ul></div>
    <div class="frame"><div class="frame-h"><span></span><span></span><span></span><em>{html.escape(c['ai_frame'])}</em></div><img src="/assets/img/shots/root-waf-{lang}.webp" width="1440" height="900" alt="" loading="lazy"></div>
  </div>
</section>

<section class="sec">
  <div class="wrap trio">
    <article class="tcard">{icon('move', 22)}<h3>{html.escape(c['mig_h'])}</h3><p>{html.escape(c['mig_p'])}</p></article>
    <article class="tcard">{icon('refresh', 22)}<h3>{html.escape(c['upd_h'])}</h3><p>{html.escape(c['upd_p'])}</p></article>
    <article class="tcard">{icon('languages', 22)}<h3>{html.escape(c['lang_h'])}</h3><p>{html.escape(c['lang_p'])}</p></article>
  </div>
</section>

<section class="sec start">
  <div class="wrap two-col">
    <div><span class="kicker">{t['install']}</span><h2>{html.escape(c['start_h'])}</h2><p class="lead">{html.escape(c['start_p'])}</p>
      <div class="cta"><a class="btn primary" href="{INSTALL[lang]}">{html.escape(c['start_btn'])} {icon('arrow', 18)}</a></div></div>
    <ul class="req">{req}</ul>
  </div>
</section>

<section class="sec faq">
  <div class="wrap narrow-wrap"><h2>{html.escape(c['faq_h'])}</h2>{faq}</div>
</section>
</main>
''' + footer(lang)
        write(HOME[lang], page)

# ---------------------------------------------------------------- diğer


def build_misc():
    for lang in ('tr', 'en'):
        pass
    t = T['tr']
    page = head('tr', 'Sayfa bulunamadı · NonePanel', t['notfound_text'], '/404.html') + header('tr', None, '/en/')
    page += f'''<main id="main" class="wrap nf"><span class="code404">404</span><h1>{t['notfound_title']} · {T['en']['notfound_title']}</h1>
<p class="lead">{t['notfound_text']}<br>{T['en']['notfound_text']}</p>
<div class="cta center"><a class="btn primary" href="/">{t['back_home']}</a><a class="btn ghost" href="/en/">{T['en']['back_home']}</a></div></main>
''' + footer('tr')
    with open(os.path.join(SITE, '404.html'), 'w', encoding='utf-8') as f:
        f.write(page)
    with open(os.path.join(SITE, 'robots.txt'), 'w') as f:
        f.write(f'User-agent: *\nAllow: /\nSitemap: {BASE_URL}/sitemap.xml\n')
    urls = ''.join(f'<url><loc>{BASE_URL}{p}</loc></url>' for p in sorted(set(PAGES)) if not p.endswith('.html'))
    with open(os.path.join(SITE, 'sitemap.xml'), 'w') as f:
        f.write(f'<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">{urls}</urlset>\n')
    # GitHub Pages: Jekyll işlemesin (assets/ altındaki dosyalar olduğu gibi yayınlansın)
    open(os.path.join(SITE, '.nojekyll'), 'w').close()


def clean():
    # yalnızca üretilen yerler silinir; install.sh, release/, CNAME, assets/img|fonts kalır
    for p in ('kilavuz', 'kurulum', 'sss', 'en', 'index.html', '404.html', 'sitemap.xml', 'robots.txt',
              'assets/search-tr.json', 'assets/search-en.json'):
        full = os.path.join(SITE, p)
        try:
            if os.path.isdir(full):
                shutil.rmtree(full)
            elif os.path.exists(full):
                os.remove(full)
        except PermissionError:
            pass  # silme izni yoksa üzerine yazılır


PAGES = []
VER = '1'
if __name__ == '__main__':
    import hashlib
    h = hashlib.sha1()
    for f in ('site.css', 'site.js', 'theme.js', 'faq.json'):
        p = os.path.join(ROOT, 'tools', 'site', f)
        h.update(open(p, 'rb').read())
    VER = h.hexdigest()[:8]
    clean()
    os.makedirs(os.path.join(SITE, 'assets'), exist_ok=True)
    for f in ('site.css', 'site.js', 'theme.js'):
        shutil.copy(os.path.join(ROOT, 'tools', 'site', f), os.path.join(SITE, 'assets', f))
    docs = load_docs()
    build_guide(docs)
    build_install()
    build_faq()
    build_landing()
    build_misc()
    print(f'{len(PAGES)} sayfa → site/ (tr kök {len(docs[("tr", "root")])}, müşteri {len(docs[("tr", "user")])})')
