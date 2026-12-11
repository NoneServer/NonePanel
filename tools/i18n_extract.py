#!/usr/bin/env python3
"""Panel kaynaklarından çevrilecek tüm Türkçe anahtarları çıkarır → JSON listesi (stdout)."""
import re, glob, json, sys, os
os.chdir(sys.argv[1] if len(sys.argv) > 1 else '.')
keys = []
def add(k):
    if k and k not in keys and re.search(r'[A-Za-zçğıöşüÇĞİÖŞÜ]', k):
        keys.append(k)
def unesc_sq(t): return re.sub(r"\\(['\\])", r'\1', t)
def unesc_dq(t): return t.encode('utf-8').decode('unicode_escape').encode('latin-1').decode('utf-8') if '\\' in t else t
TR = re.compile(r'[çğıöşüÇĞİÖŞÜ]')
files = glob.glob('resources/views/**/*.blade.php', recursive=True) + glob.glob('app/**/*.php', recursive=True) + glob.glob('bootstrap/*.php') + glob.glob('routes/*.php')
for f in files:
    s = open(f, encoding='utf-8').read()
    for m in re.finditer(r"(?:__|Locale::html|Alerts::tr)\(\s*'((?:[^'\\]|\\.)*)'", s): add(unesc_sq(m.group(1)))
    for m in re.finditer(r'(?:__|Locale::html|Alerts::tr)\(\s*"((?:[^"\\]|\\.)*)"', s): add(unesc_dq(m.group(1)))
    for m in re.finditer(r"#\[Title\('((?:[^'\\]|\\.)*)'\)\]", s): add(unesc_sq(m.group(1)))
    # const / özellik dizilerindeki Türkçe değerler ve tr() anahtarları
    for m in re.finditer(r"Alerts::tr\(\s*'((?:[^'\\]|\\.)*)'", s): add(unesc_sq(m.group(1)))
    for blk in re.finditer(r'const\s+\w+\s*=\s*\[(.*?)\];', s, re.S):
        for m in re.finditer(r"'((?:[^'\\]|\\.)*)'", blk.group(1)):
            t = unesc_sq(m.group(1))
            if TR.search(t) or (re.match(r'[A-ZÇĞİÖŞÜ][a-zçğıöşü]+( [a-zçğıöşü]+)*$', t) and t not in ('Panel',)): add(t)
# config dosyaları: değer olarak geçen Türkçe dizgeler (menü etiketleri, özellik adları, açıklamalar…)
for f in ['config/menu.php', 'config/features.php', 'config/php-extensions.php', 'config/db-privileges.php', 'config/audit-ops.php']:
    if not os.path.exists(f): continue
    s = open(f, encoding='utf-8').read()
    for m in re.finditer(r"'((?:[^'\\\n]|\\.)*)'(?!\s*=>)", s):
        t = unesc_sq(m.group(1))
        if TR.search(t) or ' ' in t and re.search(r'[a-z]{3}', t) and not re.search(r'[./_\\-]{1}\w', t) or re.match(r'[A-ZÇĞİÖŞÜ][a-zçğıöşü]{2,}$', t):
            add(t)
json.dump(keys, sys.stdout, ensure_ascii=False, indent=0)
