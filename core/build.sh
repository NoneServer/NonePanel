#!/usr/bin/env bash
# NoneCore + nonepanel CLI derleme: statik, CGO'suz, x86-64-v1 (v2 ve v3 sunucularda çalışır).
set -euo pipefail
cd "$(dirname "$0")"
VERSION=${VERSION:-0.1.0-dev+$(date -u +%Y%m%d%H%M)}
mkdir -p bin
for b in nonecore nonepanel; do
  CGO_ENABLED=0 GOOS=linux GOARCH=amd64 GOAMD64=v1 \
    go build -trimpath -ldflags "-s -w -X noneserver.com/nonecore/internal/ops.Version=${VERSION}" \
    -o "bin/$b" "./cmd/$b"
done
echo "bin/nonecore bin/nonepanel ${VERSION}"
