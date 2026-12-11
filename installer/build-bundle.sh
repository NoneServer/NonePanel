#!/usr/bin/env bash
# Geliştirme makinesinde: kurulum paketi üretir → dist/nonepanel-<sürüm>.tar.gz (+ .sha256)
# İçerik: derlenmiş NoneCore/nonepanel, installer, packaging, panel kaynağı (vendor/node_modules hariç;
# sunucuda composer/npm ile kurulur), docs/TEST-LIST.md.
set -euo pipefail
cd "$(dirname "$0")/.."
VER=${VERSION:-0.1.0-dev+$(date -u +%Y%m%d%H%M)}
NAME=nonepanel-${VER//+/-}
OUT=dist; STAGE=$(mktemp -d)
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
# Yayın dosyaları (GitHub Releases'e yüklenecek sabit adlar): get.sh bunları "latest" adresinden indirir
REL=$OUT/release; rm -rf "$REL"; mkdir -p "$REL"
cp "$OUT/$NAME.tar.gz" "$REL/nonepanel.tar.gz"
(cd "$REL" && sha256sum nonepanel.tar.gz > nonepanel.tar.gz.sha256)
install -m 0755 installer/get.sh "$REL/nonepanel-install.sh"
# GitHub Pages'teki kurulum betiği (nonepanel.noneserver.com/install.sh) her zaman installer/get.sh ile aynı
install -m 0755 installer/get.sh site/install.sh
ls -la "$OUT/$NAME.tar.gz" "$REL"
echo "Sunucuda:  cd /usr/local/src && curl -fsSLO <adres>/nonepanel-install.sh && sh nonepanel-install.sh"
