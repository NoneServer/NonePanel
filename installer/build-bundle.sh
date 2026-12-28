#!/usr/bin/env bash
# Geliştirme makinesinde: kurulum paketi üretir → dist/nonepanel-<sürüm>.tar.gz (+ .sha256)
# İçerik: derlenmiş NoneCore/nonepanel, installer, packaging, panel kaynağı (vendor/node_modules hariç;
# sunucuda composer/npm ile kurulur).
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
# iç belgeler (TEST-LIST, DECISIONS …) pakete girmez
echo "$VER" > "$D/VERSION"
tar -C panel --exclude=./vendor --exclude=./node_modules --exclude=./.env --exclude='./storage/logs/*' \
  --exclude='./storage/framework/*/*' --exclude='./bootstrap/cache/*.php' --exclude=./public/hot --exclude=./.git \
  -cf - . | (mkdir -p "$D/panel" && tar -C "$D/panel" -xf -)
# paket içinde gizli değer olmasın
if grep -rIl --exclude-dir=node_modules -E '^(DB_PASSWORD|APP_KEY)=.+' "$D/panel" 2>/dev/null | grep -v '\.env\.example$'; then
  echo "HATA: pakette gizli değer bulundu" >&2; exit 1
fi
mkdir -p "$OUT"
tar --owner=0 --group=0 --numeric-owner -C "$STAGE" -czf "$OUT/$NAME.tar.gz" "$NAME"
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
URL=${NP_RELEASE_URL:-https://github.com/NoneServer/NonePanel/releases/download/v$VER/}
if [ -n "${NP_SIGN_EXTERNAL:-}" ]; then
  # Üretim anahtarı bu makineye hiç gelmez: imzayı geliştirici kendi bilgisayarında npsign.exe ile atar
  # (dist/release/imzala.cmd), sonra installer/release-finish.sh imzayı doğrulayıp site/release'e koyar.
  N=""; [ -n "${NP_NOTES_TR:-}" ] && cp "$NP_NOTES_TR" "$REL/notes-tr.md" && N+=" -notes-tr notes-tr.md"
  [ -n "${NP_NOTES_EN:-}" ] && cp "$NP_NOTES_EN" "$REL/notes-en.md" && N+=" -notes-en notes-en.md"
  printf '@echo off\r\nrem NonePanel %s imzasi. Bu klasorde calistir: imzala.cmd npsign.exe-yolu anahtar-yolu\r\nif "%%~1"=="" (echo Kullanim: imzala.cmd C:\\yol\\npsign.exe E:\\Anahtarlar\\nonepanel-release.key & exit /b 2)\r\n"%%~1" manifest -key "%%~2" -file %s -version %s -url %s -out .%s%s\r\n' \
    "$VER" "$FILE" "$VER" "${URL%/}/$FILE" "${NP_SECURITY:+ -security}" "$N" > "$REL/imzala.cmd"
  # İmza aracı ne imzalanacağını bu dosyadan okur; imzala.cmd elle imza için yedek yol olarak kalır.
  NP_IB_VER="$VER" NP_IB_FILE="$FILE" NP_IB_URL="${URL%/}/$FILE" NP_IB_SEC="${NP_SECURITY:-}" NP_IB_MIN="${NP_MIN_VERSION:-}" \
  NP_IB_TR="${NP_NOTES_TR:+notes-tr.md}" NP_IB_EN="${NP_NOTES_EN:+notes-en.md}" python3 - "$REL/imza-bilgi.json" <<'PY'
import json, os, sys
e = os.environ
d = {"version": e["NP_IB_VER"], "file": e["NP_IB_FILE"], "url": e["NP_IB_URL"], "security": bool(e.get("NP_IB_SEC")),
     "min": e.get("NP_IB_MIN") or None, "notes_tr": e.get("NP_IB_TR") or None, "notes_en": e.get("NP_IB_EN") or None}
open(sys.argv[1], "w", encoding="utf-8").write(json.dumps(d, ensure_ascii=False, indent=2) + "\n")
PY
  echo "İmza bekleniyor: $REL (imza aracı ya da imzala.cmd)"
else
  [ -n "$KEY" ] && [ -f "$KEY" ] || { echo "HATA: imza anahtarı yok (NP_SIGN_KEY ya da NP_SIGN_EXTERNAL=1)" >&2; exit 1; }
  SIGN=$(mktemp -d); (cd core && go build -o "$SIGN/npsign" ./cmd/npsign)
  "$SIGN/npsign" manifest -key "$KEY" -file "$REL/$FILE" -version "$VER" -url "${URL%/}/$FILE" -out "$REL" \
    ${NP_SECURITY:+-security} ${NP_NOTES_TR:+-notes-tr "$NP_NOTES_TR"} ${NP_NOTES_EN:+-notes-en "$NP_NOTES_EN"}
  rm -rf "$SIGN"
fi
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
  [ -f "$REL/nonepanel.json.sig" ] && cp "$REL/nonepanel.json" "$REL/nonepanel.json.sig" site/release/
fi
ls -la "$REL"
echo "Sunucuda:  cd /usr/local/src && curl -fsSLO https://nonepanel.noneserver.com/install.sh && sh install.sh"
