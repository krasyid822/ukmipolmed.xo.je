#!/usr/bin/env bash
#
# find-syn-scr.sh — Menemukan semua skrip jalur sinkronisasi ke server FTP di proyek ini.
#
# Penggunaan:
#   ./find-syn-scr.sh               # Tampilkan daftar skrip beserta ringkasan tool & target FTP
#   ./find-syn-scr.sh -p|--paths-only  # Tampilkan hanya path relatif (satu per baris)
#   ./find-syn-scr.sh -h|--help     # Bantuan
#
set -euo pipefail

PATHS_ONLY=0
usage() { sed -n '2,9p' "$0" | sed 's/^# \{0,1\}//'; }

for arg in "$@"; do
  case "$arg" in
    -p|--paths-only) PATHS_ONLY=1 ;;
    -h|--help) usage; exit 0 ;;
    *) echo "Opsi tidak dikenal: $arg" >&2; usage; exit 1 ;;
  esac
done

REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

is_candidate_script() {
  local f="$1"
  local rel="${f#$REPO_DIR/}"
  [ "$rel" = "find-syn-scr.sh" ] && return 1

  case "$f" in
    *.sh|*.bash|*.php|*.py|*.js|*.mjs|*.pl|*.rb) return 0 ;;
  esac

  if [ -x "$f" ]; then
    local first_line=""
    IFS= read -r first_line < "$f" || true
    case "$first_line" in
      '#!'*) return 0 ;;
    esac
  fi

  return 1
}

FTP_PATTERN='ftpupload\.net|/ukmipolmed\.xo\.je/htdocs|\b(lftp|ncftp|ncftpput|ncftpget|wput)\b|curl[^\n]*ftp://|\bftp_(ssl_)?connect\b|\bftplib\b'

matches=()
while IFS= read -r abs; do
  is_candidate_script "$abs" || continue
  if grep -qE "$FTP_PATTERN" "$abs" 2>/dev/null; then
    matches+=("${abs#$REPO_DIR/}")
  fi
done < <(find "$REPO_DIR" -mindepth 1 \
  \( -name .git -o -name node_modules -o -name vendor -o -name .local -o -name .config \
     -o -name .backups -o -name .kilo -o -name .store -o -name .local-s3 -o -name seo-cache \
     -o -name .uploads -o -name .crush -o -name .freebuff -o -name docs \) -prune -o \
  -type f -print)

if [ ${#matches[@]} -eq 0 ]; then
  if [ "$PATHS_ONLY" -eq 0 ]; then
    echo "Tidak ditemukan skrip jalur sinkronisasi FTP."
  fi
  exit 0
fi

mapfile -t sorted_matches < <(printf '%s\n' "${matches[@]}" | sort -u)

if [ "$PATHS_ONLY" -eq 1 ]; then
  printf '%s\n' "${sorted_matches[@]}"
  exit 0
fi

echo "Skrip jalur sinkronisasi FTP di proyek:"
echo "---------------------------------------"

for rel in "${sorted_matches[@]}"; do
  abs="$REPO_DIR/$rel"
  tools="$(grep -oE '\b(lftp|ncftp|ncftpput|ncftpget|wput|curl|ftp_connect|ftp_ssl_connect|ftplib)\b' "$abs" 2>/dev/null | sort -u | tr '\n' ',' | sed 's/,$//; s/,/, /g' || true)"
  [ -z "$tools" ] && tools="-"

  targets="$(grep -E '^(FTP_ROOT|REMOTE_DOCROOT|REMOTE_GATEWAY)=|/ukmipolmed\.xo\.je/htdocs' "$abs" 2>/dev/null \
    | grep -oE '/ukmipolmed\.xo\.je/htdocs[^"'\''[:space:]]*' \
    | sort -u | tr '\n' ',' | sed 's/,$//; s/,/, /g' || true)"
  [ -z "$targets" ] && targets="-"

  printf '• %s\n' "$rel"
  printf '  tool   : %s\n' "$tools"
  printf '  target : %s\n' "$targets"
done

echo "---------------------------------------"
echo "Total: ${#sorted_matches[@]} skrip"
