# NonePanel kurulum ekranı yardımcıları (installer/install.sh tarafından yüklenir).
#
# İki kip:
#   süslü (terminal): ekran fd 3'e yazılır; adımların bütün çıktısı yalnızca günlüğe gider, ekranda her adım
#                     tek satırdır (dönen işaret + geçen süre). Hata olursa adımın son satırları ekrana gelir.
#   düz (terminal yok: panelden güncelleme, --plain, yönlendirilmiş çıktı): her şey hem ekrana hem günlüğe,
#                     renksiz ve olduğu gibi.
# Günlüğe hiçbir zaman renk ya da imleç kodu yazılmaz.

UI_FANCY=0
# dil: NP_LANG=en ile İngilizce
t() { if [ "${NP_LANG:-tr}" = en ]; then printf '%s' "$2"; else printf '%s' "$1"; fi; }
UI_T0=$(date +%s)
UI_N=0
UI_TOTAL=0

ui_init() { # günlük, süslü(0/1)
  UI_LOG=$1; UI_FANCY=$2
  if [ "$UI_FANCY" = 1 ]; then
    exec 3>&1 4>&2
    exec >>"$UI_LOG" 2>&1
    C_B=$'\e[1m'; C_D=$'\e[2m'; C_G=$'\e[32m'; C_R=$'\e[31m'; C_Y=$'\e[33m'; C_C=$'\e[36m'; C_M=$'\e[38;5;204m'; C_P=$'\e[38;5;141m'; C_N=$'\e[0m'
    trap 'printf "\e[?25h" >&3' EXIT
  else
    exec > >(tee -a "$UI_LOG") 2>&1
    exec 3>&1 4>&2
    C_B=; C_D=; C_G=; C_R=; C_Y=; C_C=; C_M=; C_P=; C_N=
  fi
}

# ekrana yaz (süslü kipte ayrıca günlüğe renksiz kopya)
ui() {
  if [ "$UI_FANCY" = 1 ]; then
    printf '%b\n' "$*" >&3
    printf '%b\n' "$*" | sed 's/\x1b\[[0-9;?]*[A-Za-z]//g'
  else
    printf '%b\n' "$*" | sed 's/\x1b\[[0-9;?]*[A-Za-z]//g'
  fi
}

ui_dur() { # saniye → "1 dk 05 sn" / "42 sn"
  local s=$1
  if [ "$s" -ge 60 ]; then printf "%d $(t dk min) %02d $(t sn s)" $((s / 60)) $((s % 60)); else printf "%d $(t sn s)" "$s"; fi
}

ui_banner() { # sürüm sunucu ip kip
  local v=$1 h=$2 ip=$3 mode=$4
  ui ""
  ui "  ${C_M}${C_B}███╗   ██╗ ██████╗ ███╗   ██╗███████╗${C_P}██████╗  █████╗ ███╗   ██╗███████╗██╗${C_N}"
  ui "  ${C_M}${C_B}████╗  ██║██╔═══██╗████╗  ██║██╔════╝${C_P}██╔══██╗██╔══██╗████╗  ██║██╔════╝██║${C_N}"
  ui "  ${C_M}${C_B}██╔██╗ ██║██║   ██║██╔██╗ ██║█████╗  ${C_P}██████╔╝███████║██╔██╗ ██║█████╗  ██║${C_N}"
  ui "  ${C_M}${C_B}██║╚██╗██║██║   ██║██║╚██╗██║██╔══╝  ${C_P}██╔═══╝ ██╔══██║██║╚██╗██║██╔══╝  ██║${C_N}"
  ui "  ${C_M}${C_B}██║ ╚████║╚██████╔╝██║ ╚████║███████╗${C_P}██║     ██║  ██║██║ ╚████║███████╗███████╗${C_N}"
  ui "  ${C_M}${C_B}╚═╝  ╚═══╝ ╚═════╝ ╚═╝  ╚═══╝╚══════╝${C_P}╚═╝     ╚═╝  ╚═╝╚═╝  ╚═══╝╚══════╝╚══════╝${C_N}"
  ui "  ${C_D}$(t 'güvenli hosting kontrol paneli' 'secure hosting control panel') · nonepanel.noneserver.com${C_N}"
  ui ""
  ui "  ${C_B}$(t Sürüm Version)${C_N}  $v ($mode)    ${C_B}$(t Sunucu Server)${C_N}  $h    ${C_B}IP${C_N}  $ip"
}

ui_section() { ui ""; ui "  ${C_B}$*${C_N}"; }

# ui_run "Başlık" komut… — bir adımı çalıştırır. Süslü kipte arka planda, dönen işaret ve süreyle.
# Hata olursa adımın son satırlarını gösterip 1 döner.
UI_SPIN=(⠋ ⠙ ⠹ ⠸ ⠼ ⠴ ⠦ ⠧ ⠇ ⠏)
ui_run() {
  local title=$1; shift
  UI_N=$((UI_N + 1))
  local tag; tag=$(printf '[%2d/%d]' "$UI_N" "$UI_TOTAL")
  local t0; t0=$(date +%s)
  printf '\n==> %s %s\n' "$tag" "$title"            # günlükteki adım başlığı
  local start; start=$(wc -l <"$UI_LOG")
  local rc=0
  if [ "$UI_FANCY" = 1 ]; then
    ( "$@" ) </dev/null &
    local pid=$! i=0
    printf '\e[?25l' >&3
    while kill -0 "$pid" 2>/dev/null; do
      printf '\r\e[K  %s %s %s %s' "${C_D}$tag${C_N}" "$title" "${C_C}${UI_SPIN[i % 10]}${C_N}" "${C_D}$(ui_dur $(($(date +%s) - t0)))${C_N}" >&3
      i=$((i + 1)); sleep 0.15
    done
    wait "$pid" || rc=$?
    printf '\e[?25h' >&3
    local d; d=$(ui_dur $(($(date +%s) - t0)))
    if [ $rc -eq 0 ]; then
      printf '\r\e[K  %s %s %s %s\n' "${C_D}$tag${C_N}" "$title" "${C_G}✔${C_N}" "${C_D}$d${C_N}" >&3
    else
      printf '\r\e[K  %s %s %s %s\n' "${C_D}$tag${C_N}" "$title" "${C_R}✘${C_N}" "${C_D}$d${C_N}" >&3
      printf '\n  %s%s%s\n' "$C_R" "$(t 'Bu adımın son satırları:' "This step's last lines:")" "$C_N" >&3
      tail -n +"$((start + 1))" "$UI_LOG" | sed 's/\x1b\[[0-9;?]*[A-Za-z]//g' | grep -v '^\s*$' | tail -25 | sed 's/^/    /' >&3
    fi
  else
    # arka planda + wait: işlev içindeki "set -e" bir "||" bağlamında kapanmasın
    ( "$@" ) </dev/null &
    wait $! || rc=$?
    if [ $rc -eq 0 ]; then echo "    $(t tamam done) ($(ui_dur $(($(date +%s) - t0))))"; else echo "    $(t HATA ERROR) ($(t 'çıkış kodu' 'exit code') $rc)"; fi
  fi
  printf -- '--- %s: %s (%s)\n' "$title" "$([ $rc -eq 0 ] && t tamam done || echo "$(t HATA ERROR) $rc")" "$(ui_dur $(($(date +%s) - t0)))"
  return $rc
}

# ui_ask "Soru" değişken [gizli] — terminalden okur (süslü kipte)
ui_ask() {
  local q=$1 var=$2 secret=${3:-0} v
  if [ "$secret" = 1 ]; then
    IFS= read -r -s -p "    $q: " v </dev/tty 2>&3; printf '\n' >&3
  else
    IFS= read -r -p "    $q: " v </dev/tty 2>&3
  fi
  printf -v "$var" '%s' "$v"
}

# ui_checklist: COMP_KEYS / COMP_TITLE / COMP_NOTE / COMP_ON dizileri üzerinde numarayla aç/kapa
ui_checklist() {
  local n=${#COMP_KEYS[@]} lines i ans
  local first=1
  while true; do
    if [ $first -eq 0 ]; then printf '\e[%dA\e[J' "$lines" >&3; fi
    first=0; lines=0
    for ((i = 0; i < n; i++)); do
      local box="${C_D}[ ]${C_N}"; [ "${COMP_ON[i]}" = 1 ] && box="${C_G}[✔]${C_N}"
      printf '    %s%2d%s  %b  %s %s\n' "$C_B" $((i + 1)) "$C_N" "$box" "${COMP_TITLE[i]}" "${C_D}${COMP_NOTE[i]}${C_N}" >&3
      lines=$((lines + 1))
    done
    printf '\n    %s%s%s\n' "$C_D" "$(t 'Numarayla işaretle/kaldır (ör. 4 ya da 4 5), a = hepsi, h = hiçbiri, Enter = devam' 'Toggle by number (e.g. 4 or 4 5), a = all, n = none, Enter = continue')" "$C_N" >&3
    lines=$((lines + 2))
    IFS= read -r -p "    $(t Seçim Choice): " ans </dev/tty 2>&3
    lines=$((lines + 1))
    [ -z "$ans" ] && break
    case $ans in
      a|A) for ((i = 0; i < n; i++)); do COMP_ON[i]=1; done ;;
      h|H|n|N) for ((i = 0; i < n; i++)); do COMP_ON[i]=0; done ;;
      *) for x in ${ans//,/ }; do
           if [[ $x =~ ^[0-9]+$ ]] && [ "$x" -ge 1 ] && [ "$x" -le "$n" ]; then
             COMP_ON[x - 1]=$((1 - COMP_ON[x - 1]))
           fi
         done ;;
    esac
  done
}
