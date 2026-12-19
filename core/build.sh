#!/usr/bin/env bash
# NoneCore + nonepanel CLI derleme: statik, CGO'suz, x86-64-v1 (v2 ve v3 sunucularda çalışır).
set -euo pipefail
cd "$(dirname "$0")"
VERSION=${VERSION:-0.1.0-dev+$(date -u +%Y%m%d%H%M)}
# Yayın anahtarları (karar #126): packaging/release-keys.txt (üretim) + geliştirme sürümlerinde .devkeys/release-dev.pub
KEYS=$( (grep -v '^\s*#' ../packaging/release-keys.txt 2>/dev/null || true) | tr -s ' \n' ',' | sed 's/^,//;s/,$//')
if [[ $VERSION == *-dev* && -f ../.devkeys/release-dev.pub ]]; then
  KEYS=$(printf '%s,%s' "$KEYS" "$(tr -d ' \n' < ../.devkeys/release-dev.pub)" | sed 's/^,//')
fi
if [[ $VERSION != *-dev* && -z $KEYS ]]; then echo "HATA: yayın derlemesinde üretim anahtarı yok (packaging/release-keys.txt)" >&2; exit 1; fi
mkdir -p bin
for b in nonecore nonepanel; do
  CGO_ENABLED=0 GOOS=linux GOARCH=amd64 GOAMD64=v1 \
    go build -trimpath -ldflags "-s -w -X noneserver.com/nonecore/internal/ops.Version=${VERSION} -X noneserver.com/nonecore/internal/ops.ReleaseKeys=${KEYS}" \
    -o "bin/$b" "./cmd/$b"
done
echo "bin/nonecore bin/nonepanel ${VERSION}"
