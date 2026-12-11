#!/usr/bin/env python3
"""Çevrilmemiş Türkçe metin denetimi: __()/Locale::html/Locale::c/Alerts::tr dışında kalan Türkçe sözcükleri bulur.
Sözlük: çeviri anahtarlarındaki sözcükler (İngilizce çevirilerde de geçenler hariç)."""
import json, re, glob, os, sys
root = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'panel')
en = json.load(open(os.path.join(root, 'lang', 'en.json'), encoding='utf-8'))
W = re.compile(r"[A-Za-zÇĞİÖŞÜçğıöşüâî]+")
low = lambda w: w.replace('I', 'ı').replace('İ', 'i').lower()
tr_words = {low(w) for k in en for w in W.findall(k) if len(w) >= 3}
en_words = {low(w) for v in en.values() for w in W.findall(v)}
vocab = tr_words - en_words - {'var', 'php', 'ini', 'www', 'ssl', 'nginx', 'dnf', 'acme', 'sftp', 'mysql', 'mariadb', 'cron'}
CALL = re.compile(r"""(?:__|trans_choice|Locale::html|Locale::c|Alerts::tr|@lang)\(\s*(?:'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*")(?:\s*,\s*'[^']*'(?=\s*[,)]))?""")
ATTR = re.compile(r'\b(class|style|wire:[\w.:-]+|x-[\w.:-]+|id|for|name|type|href|route)="[^"]*"')
COMMENT = re.compile(r"\{\{--.*?--\}\}|/\*.*?\*/|^\s*//.*$|\s#\s.*$|<!--.*?-->", re.S | re.M)
hits = 0
files = glob.glob(os.path.join(root, 'resources/views/**/*.blade.php'), recursive=True) + glob.glob(os.path.join(root, 'app/**/*.php'), recursive=True)
for f in sorted(files):
    if '/mail/' in f or f.endswith('welcome.blade.php'):
        continue
    src = open(f, encoding='utf-8').read()
    s = COMMENT.sub(lambda m: '\n' * m.group(0).count('\n'), src)
    s = CALL.sub(lambda m: '__()' + '\n' * m.group(0).count('\n'), s)
    s = ATTR.sub('', s)
    for i, line in enumerate(s.split('\n'), 1):
        bad = [w for w in W.findall(line) if low(w) in vocab]
        if bad:
            hits += 1
            print(f"{os.path.relpath(f, root)}:{i}: {' '.join(dict.fromkeys(bad))}  |  {line.strip()[:140]}")
print(f"\n{hits} satır", file=sys.stderr)
