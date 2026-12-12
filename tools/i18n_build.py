#!/usr/bin/env python3
"""tools/en/*.txt (sıra<TAB>İngilizce) + anahtar listesi → panel/lang/en.json. Ek dosyalar: tools/en/*.json (anahtar→çeviri)."""
import json, glob, os, sys
root = os.path.dirname(os.path.abspath(__file__))
keys = json.load(open(os.path.join(root, 'en', 'keys-v1.json')))
out = {}
import subprocess as _sp
used = set(json.loads(_sp.run(['python3', os.path.join(root, 'i18n_extract.py')], cwd=os.path.join(root, '..', 'panel'), capture_output=True, text=True, check=True).stdout))
cfgkeys = json.load(open(os.path.join(root, 'en', 'cfgkeys-v1.json')))
for f in sorted(x for x in glob.glob(os.path.join(root, 'en', '*.txt')) if not os.path.basename(x).startswith('go')):
    ks = cfgkeys if os.path.basename(f).startswith('cfg') else keys
    for line in open(f, encoding='utf-8'):
        line = line.rstrip('\n')
        if not line.strip(): continue
        i, en = line.split('\t', 1)
        k = ks[int(i)]
        if ks is keys and k not in used:
            continue  # artık kullanılmayan metin
        out[k] = en.replace('\\n', '\n')
for f in sorted([x for x in glob.glob(os.path.join(root, 'en', '*.json')) if 'keys-v1' not in x]):
    out.update(json.load(open(f, encoding='utf-8')))
p = os.path.join(root, '..', 'panel', 'lang', 'en.json')
json.dump(out, open(p, 'w', encoding='utf-8'), ensure_ascii=False, indent=4, sort_keys=True)
# trans_choice anahtar Türkçe dosyada yoksa doğrudan yedek dile (en) geçer: çoğul anahtarlar tr.json'da kendileriyle eşlenir
tp = os.path.join(root, '..', 'panel', 'lang', 'tr.json')
tr = json.load(open(tp, encoding='utf-8'))
tr = {k: v for k, v in tr.items() if '|' not in k or k in out}
for k in out:
    if '|' in k:
        tr[k] = k
json.dump(tr, open(tp, 'w', encoding='utf-8'), ensure_ascii=False, indent=4, sort_keys=True)
print(len(out), 'çeviri →', p)

# --- NoneCore (Go) kataloğu: tools/en/go*.txt + go-keys-v1.json → core/internal/ops/catalog_en.go
gkeys = json.load(open(os.path.join(root, 'en', 'go-keys-v1.json'), encoding='utf-8'))
gm = {"kaynak": "resources", "sistem": "system"}
for f in sorted(glob.glob(os.path.join(root, 'en', 'go*.txt'))):
    for line in open(f, encoding='utf-8'):
        line = line.rstrip('\n')
        if line.strip():
            i, en = line.split('\t', 1)
            gm[gkeys[int(i)]] = en
q = lambda s: json.dumps(s, ensure_ascii=False)
w = max(len(q(k)) for k in gm)
lines = ['// Kod üretildi: tools/en/go*.txt + tools/en/go-keys-v1.json (python3 tools/i18n_build.py). Elle düzenleme yerine kaynağı değiştir.', '', 'package ops', '', 'var catalogEN = map[string]string{']
lines += [f'\t{q(k)}: {q(gm[k])},' for k in sorted(gm)]
lines.append('}')
gp = os.path.join(root, '..', 'core', 'internal', 'ops', 'catalog_en.go')
open(gp, 'w', encoding='utf-8').write('\n'.join(lines) + '\n')
print(len(gm), 'Go çevirisi →', gp, '(gofmt ile hizalandı)')
import shutil, subprocess
g = shutil.which('gofmt') or os.path.expanduser('~/go/bin/gofmt')
if os.path.exists(g):
    # gofmt -w geçici dosya bırakabiliyor (silme izni olmayan klasörlerde); çıktıyı kendimiz yazalım
    r = subprocess.run([g, gp], capture_output=True, text=True, check=False)
    if r.returncode == 0 and r.stdout:
        open(gp, 'w', encoding='utf-8').write(r.stdout)
