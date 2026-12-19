#!/usr/bin/env bash
# Geliştirme makinesinde: kurulum paketi üretir → dist/nonepanel-<sürüm>.tar.gz (+ .sha256)
# İçerik: derlenmiş NoneCore/nonepanel, installer, packaging, panel kaynağı (vendor/node_modules hariç;
# sunucuda composer/npm ile kurulur), docs/TEST-LIST.md.
set -euo pipefail
cd "$(dirname "$0")/.."
VER=${VERSION:-0.1.0-dev+$(date -u +%Y%m%d%H%M)}
NAME=nonepanel-${VER//+/-}
OUT=${NP_OUT:-dist}; STAGE=$(mktemp -d)
trap 'rm -rf "$STAGE"' EXIT

echo "NoneCore derleniyor ($VER)"
(cd core && go vet ./... && go test ./internal/... >/dev/null && VERSION=$VER ./build.sh >/dev/null)

D=$STAGE/$NAME
mkdir -p "$D/core/bin" "$D/docs"
cp core/bin/nonecore core/bin/nonepanel "$D/core/bin/"
cp -r installer packaging "$D/"
[ -f docs/TEST-LIST.md ] && cp docs/TEST-LIST.md "$D/docs/" || true
echo "$VER" > "$D/VERSION"
tar -C panel --exclude=./vendor --exclude=./node_modules --exclude=./.env --exclude='./storage/logs/*' \
  --exclude='./storage/framework/*/*' --exclude='./bootstrap/cache/*.php' --exclude=./public/hot --exclude=./.git \
  -cf - . | (mkdir -p "$D/panel" && tar -C "$D/panel" -xf -)
# paket içinde gizli değer olmasın
if grep -rIl --exclude-dir=node_modules -E '^(DB_PASSWORD|APP_KEY)=.+' "$D/panel" 2>/dev/null | grep -v '\.env\.example$'; then
  echo "HATA: pakette gizli değer bulundu" >&2; exit 1
fi
mkdir -p "$OUT"
tar -C "$STAGE" -czf "$OUT/$NAME.tar.gz" "$NAME"
(cd "$OUT" && sha256sum "$NAME.tar.gz" > "$NAME.tar.gz.sha256")
# Yayın dosyaları (karar #126). GitHub Releases'e sürüm etiketiyle (v<sürüm>) yüklenir:
#   nonepanel-<sürüm>.tar.gz  nonepanel.json  nonepanel.json.sig  nonepanel-install.sh
# nonepanel.json(.sig) ayrıca site/release/ altına (GitHub Pages: nonepanel.noneserver.com/release/) kopyalanır.
# İmza: NP_SIGN_KEY (üretim anahtarı, çevrimdışı). Geliştirme sürümlerinde varsayılan .devkeys/release-dev.key.
# NP_RELEASE_URL: paketin indirileceği klasör adresi; NP_SECURITY=1 güvenlik sürümü; NP_NOTES_TR / NP_NOTES_EN not dosyaları.
REL=$OUT/release; rm -rf "$REL"; mkdir -p "$REL"
FILE=nonepanel-${VER//+/-}.tar.gz
cp "$OUT/$NAME.tar.gz" "$REL/$FILE"
KEY=${NP_SIGN_KEY:-}
if [ -z "$KEY" ] && [[ $VER == *-dev* ]]; then KEY=.devkeys/release-dev.key; fi
[ -n "$KEY" ] && [ -f "$KEY" ] || { echo "HATA: imza anahtarı yok (NP_SIGN_KEY)" >&2; exit 1; }
URL=${NP_RELEASE_URL:-https://github.com/NoneServer/NonePanel/releases/download/v$VER/}
SIGN=$(mktemp -d); (cd core && go build -o "$SIGN/npsign" ./cmd/npsign)
"$SIGN/npsign" manifest -key "$KEY" -file "$REL/$FILE" -version "$VER" -url "${URL%/}/$FILE" -out "$REL" \
  ${NP_SECURITY:+-security} ${NP_NOTES_TR:+-notes-tr "$NP_NOTES_TR"} ${NP_NOTES_EN:+-notes-en "$NP_NOTES_EN"}
rm -rf "$SIGN"
# kurulum betiği: güvenilen anahtarlar PEM olarak gömülür (sunucuda openssl ile doğrulanır)
PEMS=""
for line in $( (grep -v '^\s*#' packaging/release-keys.txt || true) ) $( [[ $VER == *-dev* ]] && cat .devkeys/release-dev.pub 2>/dev/null ); do
  b64=${line##*:}
  der=$( { printf '\x30\x2a\x30\x05\x06\x03\x2b\x65\x70\x03\x21\x00'; printf '%s' "$b64" | base64 -d; } | base64 -w0)
  PEMS+="-----BEGIN PUBLIC KEY-----\n$der\n-----END PUBLIC KEY-----\n"
done
[ -n "$PEMS" ] || { echo "HATA: kurulum betiği için anahtar yok" >&2; exit 1; }
python3 - "$PEMS" "$REL/nonepanel-install.sh" <<'PY'
import sys,re
pems=sys.argv[1].replace('\\n','\n')
s=open('installer/get.sh').read()
s=re.sub(r"(?s)# >>> NP_KEYS\n.*?# <<< NP_KEYS", "# >>> NP_KEYS\nNP_KEYS='"+pems+"'\n# <<< NP_KEYS", s)
open(sys.argv[2],'w').write(s)
PY
chmod 0755 "$REL/nonepanel-install.sh"
# GitHub Pages'e yalnızca yayın sürümleri gider (geliştirme anahtarı ve deneme adresleri depoya girmesin)
if [[ $VER != *-dev* ]]; then
  mkdir -p site/release
  cp "$REL/nonepanel-install.sh" site/install.sh
  cp "$REL/nonepanel.json" "$REL/nonepanel.json.sig" site/release/
fi
ls -la "$REL"
echo "Sunucuda:  cd /usr/local/src && curl -fsSLO https://nonepanel.noneserver.com/install.sh && sh install.sh"
