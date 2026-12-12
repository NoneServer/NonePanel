#!/bin/bash
# NonePanel WAF derlemesi (karar #103): libmodsecurity + nginx bağlayıcısı + yajl, sabitlenmiş ve
# SHA-256 ile doğrulanmış kaynaklardan; nginx modülü dağıtımın nginx-mod-devel'iyle (aynı ABI) derlenir.
# "nonecore component-setup waf install" çalıştırır (root, systemd birimi içinde). Derleme araçları
# iş bitince kaldırılır (dnf history undo). Kurulum yolu: /opt/nonepanel/waf
set -euo pipefail
umask 022

MODSEC_VER=3.0.17
MODSEC_SHA=f283b33d5c21130fd3a15c84a93a1abe12bd1949edaf44288b12af571b671a50
CONN_VER=1.0.4
CONN_SHA=6bdc7570911be884c1e43aaf85046137f9fde0cfa0dd4a55b853c81c45a13313
YAJL_VER=2.1.0
YAJL_SHA=3fb73364a5a30efe615046d07e6db9d09fd2b41c763c5f7d3bfb121cd5c5ac5a
CRS_VER=4.25.2
CRS_SHA=a2d4b2a5bb4f397f7e40d4e22d0346350706a5f17c1cfefc09e8b9740e00d87e
WP_VER=1.2.0
WP_SHA=8a1fc80dcf6030b13f856dcaa72dcac898b4375fe5a41689ed96d6e895929439

PREFIX=/opt/nonepanel/waf
MODDIR=/usr/lib64/nginx/modules
CRSDIR=/usr/share/nonepanel/crs
WORK=$(mktemp -d /var/tmp/np-waf-build.XXXXXX)
trap 'rm -rf "$WORK"' EXIT
log() { printf '\n== %s\n' "$*"; }

fetch() { # url dosya sha
    curl -fsSL --retry 3 --max-time 300 -o "$WORK/$2" "$1"
    echo "$3  $WORK/$2" | sha256sum -c --quiet - || { echo "SHA-256 uyuşmuyor: $2" >&2; exit 1; }
}

log "kaynaklar indiriliyor"
fetch "https://github.com/owasp-modsecurity/ModSecurity/releases/download/v$MODSEC_VER/modsecurity-v$MODSEC_VER.tar.gz" modsec.tgz $MODSEC_SHA
fetch "https://github.com/owasp-modsecurity/ModSecurity-nginx/releases/download/v$CONN_VER/ModSecurity-nginx-v$CONN_VER.tar.gz" conn.tgz $CONN_SHA
fetch "https://github.com/lloyd/yajl/archive/refs/tags/$YAJL_VER.tar.gz" yajl.tgz $YAJL_SHA
fetch "https://github.com/coreruleset/coreruleset/releases/download/v$CRS_VER/coreruleset-$CRS_VER-minimal.tar.gz" crs.tgz $CRS_SHA
fetch "https://github.com/coreruleset/wordpress-rule-exclusions-plugin/archive/refs/tags/v$WP_VER.tar.gz" wp.tgz $WP_SHA

log "derleme araçları kuruluyor"
dnf -y -q install --setopt=install_weak_deps=False pcre2 libxml2 >/dev/null
before=$(dnf history list 2>/dev/null | awk 'NR>2 && $1 ~ /^[0-9]+$/ {print $1; exit}')
dnf -y -q install --setopt=install_weak_deps=False --enablerepo=crb gcc gcc-c++ make cmake autoconf automake libtool \
    pcre2-devel libxml2-devel nginx-mod-devel
after=$(dnf history list 2>/dev/null | awk 'NR>2 && $1 ~ /^[0-9]+$/ {print $1; exit}')
cleanup_tools() {
    if [ -n "$after" ] && [ "$after" != "$before" ]; then
        log "derleme araçları kaldırılıyor"
        dnf -y -q history undo "$after" >/dev/null 2>&1 || echo "uyarı: derleme araçları kaldırılamadı (dnf history undo $after)"
    fi
}
trap 'cleanup_tools; rm -rf "$WORK"' EXIT

NGX_SRC=$(rpm -ql nginx-mod-devel | grep -E '^/usr/src/nginx-[^/]+$' | head -1)
[ -d "$NGX_SRC" ] || { echo "nginx kaynak ağacı bulunamadı" >&2; exit 1; }
NGX_VER=$(rpm -q --qf '%{VERSION}-%{RELEASE}' nginx)
[ "$NGX_SRC" = "/usr/src/nginx-$NGX_VER" ] || { echo "nginx ($NGX_VER) ile nginx-mod-devel ($NGX_SRC) sürümleri farklı; önce nginx'i güncelle" >&2; exit 1; }
JOBS=$(nproc); [ "$JOBS" -gt 4 ] && JOBS=4

log "yajl $YAJL_VER"
mkdir -p "$WORK/yajl" "$WORK/yajl-inst"
tar -xzf "$WORK/yajl.tgz" -C "$WORK/yajl" --strip-components=1
( cd "$WORK/yajl" && mkdir build && cd build && cmake -DCMAKE_INSTALL_PREFIX="$WORK/yajl-inst" -DCMAKE_POSITION_INDEPENDENT_CODE=ON .. >/dev/null && make -j"$JOBS" >/dev/null && make install >/dev/null )
# yalnızca statik kütüphane: libmodsecurity'ye gömülsün
rm -f "$WORK"/yajl-inst/lib*/libyajl.so*
YLIB=$(dirname "$(find "$WORK/yajl-inst" -name 'libyajl_s.a' | head -1)")
ln -sf libyajl_s.a "$YLIB/libyajl.a"

log "libmodsecurity $MODSEC_VER (birkaç dakika sürer)"
mkdir -p "$WORK/modsec"
tar -xzf "$WORK/modsec.tgz" -C "$WORK/modsec" --strip-components=1
( cd "$WORK/modsec" && \
  YAJL_CFLAGS="-I$WORK/yajl-inst/include" YAJL_LDADD="-L$YLIB -lyajl" \
  ./configure --prefix="$PREFIX" --with-yajl="$WORK/yajl-inst" --with-pcre2 \
      --without-lua --without-maxmind --without-geoip --without-lmdb --without-curl --without-ssdeep \
      --disable-doxygen-doc --disable-examples --disable-dependency-tracking >/dev/null && \
  make -j"$JOBS" >/dev/null && rm -rf "$PREFIX.new" && make install DESTDIR="$WORK/stage" >/dev/null )

log "nginx bağlayıcısı $CONN_VER (nginx $NGX_VER)"
mkdir -p "$WORK/conn"
tar -xzf "$WORK/conn.tgz" -C "$WORK/conn" --strip-components=1
cp -a "$NGX_SRC" "$WORK/ngx"
( cd "$WORK/ngx" && \
  MODSECURITY_INC="$WORK/stage$PREFIX/include" MODSECURITY_LIB="$WORK/stage$PREFIX/lib" \
  ./configure --with-compat --with-cc-opt="-O2 -fPIC $(pcre2-config --cflags 2>/dev/null)" \
      --with-ld-opt="-Wl,-E -Wl,-rpath,$PREFIX/lib" --add-dynamic-module="$WORK/conn" >/dev/null && \
  make -j"$JOBS" modules >/dev/null )

log "kuruluyor"
rm -rf "$PREFIX.old"; [ -d "$PREFIX" ] && mv "$PREFIX" "$PREFIX.old"
mkdir -p "$(dirname "$PREFIX")"
cp -a "$WORK/stage$PREFIX" "$PREFIX"
rm -rf "$PREFIX/include" "$PREFIX"/lib/*.a "$PREFIX"/lib/*.la "$PREFIX/lib/pkgconfig" "$PREFIX/bin"
strip --strip-unneeded "$PREFIX"/lib/libmodsecurity.so.* "$WORK/ngx/objs/ngx_http_modsecurity_module.so" 2>/dev/null || true
install -m 0755 "$WORK/ngx/objs/ngx_http_modsecurity_module.so" "$MODDIR/ngx_http_modsecurity_module.so.new"
mv -f "$MODDIR/ngx_http_modsecurity_module.so.new" "$MODDIR/ngx_http_modsecurity_module.so"
restorecon -RF "$PREFIX" "$MODDIR" 2>/dev/null || true
rm -rf "$CRSDIR.new" && mkdir -p "$CRSDIR.new"
tar -xzf "$WORK/crs.tgz" -C "$CRSDIR.new" --strip-components=1
mkdir -p "$WORK/wp" "$CRSDIR.new/nonepanel-plugins"
tar -xzf "$WORK/wp.tgz" -C "$WORK/wp" --strip-components=1
cp "$WORK"/wp/plugins/*.conf "$CRSDIR.new/nonepanel-plugins/"
rm -rf "$CRSDIR.old"; [ -d "$CRSDIR" ] && mv "$CRSDIR" "$CRSDIR.old"
mv "$CRSDIR.new" "$CRSDIR"; rm -rf "$CRSDIR.old" "$PREFIX.old"
cp "$WORK/modsec/unicode.mapping" "$PREFIX/unicode.mapping"
mkdir -p /var/lib/nonepanel/waf
printf '{"modsecurity":"%s","connector":"%s","crs":"%s","wordpress":"%s","nginx":"%s","built":"%s"}\n' \
    "$MODSEC_VER" "$CONN_VER" "$CRS_VER" "$WP_VER" "$NGX_VER" "$(date -u +%FT%TZ)" > /var/lib/nonepanel/waf/build.json
log "tamam: libmodsecurity $MODSEC_VER, bağlayıcı $CONN_VER, CRS $CRS_VER, nginx $NGX_VER"
