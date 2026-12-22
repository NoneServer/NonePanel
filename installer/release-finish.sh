#!/usr/bin/env bash
# Dış imzadan sonra (NP_SIGN_EXTERNAL=1): imzayı packaging/release-keys.txt'teki anahtarlarla doğrular,
# paketin SHA-256'sını denetler ve sürüm bildirimini site/release/'e koyar (GitHub Pages).
# Kullanım: installer/release-finish.sh [dist/release]
set -euo pipefail
cd "$(dirname "$0")/.."
REL=${1:-dist/release}
[ -f "$REL/nonepanel.json" ] && [ -f "$REL/nonepanel.json.sig" ] || { echo "HATA: $REL içinde nonepanel.json(.sig) yok — önce imzala.cmd" >&2; exit 1; }
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
(cd core && go build -o "$T/npsign" ./cmd/npsign)
grep -v '^\s*#' packaging/release-keys.txt | sed '/^\s*$/d' > "$T/keys"
[ -s "$T/keys" ] || { echo "HATA: packaging/release-keys.txt boş" >&2; exit 1; }
"$T/npsign" verify "$REL/nonepanel.json" "$REL/nonepanel.json.sig" "$T/keys"
python3 - "$REL" <<'PY'
import hashlib, json, os, sys
rel = sys.argv[1]; m = json.load(open(os.path.join(rel, 'nonepanel.json')))
f = os.path.join(rel, os.path.basename(m['url']))
h = hashlib.sha256(open(f, 'rb').read()).hexdigest()
assert h == m['sha256'], 'SHA-256 tutmuyor'
assert os.path.getsize(f) == m['size'], 'boyut tutmuyor'
print('paket doğrulandı:', os.path.basename(f), m['version'])
PY
mkdir -p site/release
cp "$REL/nonepanel.json" "$REL/nonepanel.json.sig" site/release/
cp "$REL/nonepanel-install.sh" site/install.sh
echo "site/release güncellendi. GitHub'da v$(python3 -c "import json;print(json.load(open('$REL/nonepanel.json'))['version'])") etiketiyle Release aç ve şunları ekle:"
ls -1 "$REL" | grep -E '\.tar\.gz$|^nonepanel\.json(\.sig)?$|^nonepanel-install\.sh$' | sed 's/^/  /'
