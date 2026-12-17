#!/usr/bin/env bash
#
# localhost.sh — Jalankan aplikasi untuk uji lokal memakai PHP built-in server.
#
# Pemakaian:
#   ./localhost.sh              # default http://127.0.0.1:8000/
#   PORT=8080 ./localhost.sh    # ganti port
#   HOST=0.0.0.0 ./localhost.sh # akses dari perangkat lain di LAN
#   bash localhost.sh           # jika belum chmod +x
#
# Catatan: server bawaan PHP tidak memproses .htaccess; rewrite ditangani
# oleh router.php (blog pretty URL, /admin/, sitemap.xml).
set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
HOST="${HOST:-127.0.0.1}"
PORT="${PORT:-8000}"

# Matikan server PHP built-in lama di port yang sama agar OPcache
# (bytecode cache) benar-benar dibersihkan saat restart.
if command -v lsof >/dev/null 2>&1; then
    OLD_PID=$(lsof -ti tcp:"${PORT}" 2>/dev/null || true)
    if [ -n "$OLD_PID" ]; then
        echo "Menghentikan server lama di port ${PORT} (PID: ${OLD_PID})..."
        kill "$OLD_PID" 2>/dev/null || true
        sleep 1
    fi
fi
pkill -f "php .*-S .*:${PORT}.*router.php" 2>/dev/null || true

# Server bawaan PHP hanya punya satu worker secara default, sehingga satu
# request lambat (S3/lock) menahan semua request lain — termasuk aset CSS/JS —
# dan terasa seperti server macet. Aktifkan beberapa worker di Linux/macOS.
if [ -z "${PHP_CLI_SERVER_WORKERS:-}" ] && [ "$(uname -s)" != "Windows_NT" ]; then
  PHP_CLI_SERVER_WORKERS=8
fi
export PHP_CLI_SERVER_WORKERS
export UKMI_LOCAL_S3="${UKMI_LOCAL_S3:-1}"

if ! command -v php >/dev/null 2>&1; then
  echo "PHP tidak ditemukan di PATH. Pasang PHP 8+ dulu." >&2
  exit 1
fi

if [ ! -f "$DIR/data.json" ]; then
  echo "Peringatan: data.json tidak ada. Beberapa fitur butuh data (buat dari default.json bila perlu)." >&2
fi

echo "== Uji lokal UKMI POLMED =="
echo "Subsistem Utama:"
echo "  Home        : http://$HOST:$PORT/"
echo "  Blog        : http://$HOST:$PORT/blog  (pretty: /blog/<slug>, /blog/arsip)"
echo "  Admin       : http://$HOST:$PORT/admin  (login: /login)"
echo "  Menulis     : http://$HOST:$PORT/menulis  (panel penulis)"
echo "  Penulis     : http://$HOST:$PORT/penulis  (profil: /penulis/<username>)"
echo "  Asesmen     : http://$HOST:$PORT/asesmen"
echo "  FAQ         : http://$HOST:$PORT/faq"
echo "  Kotak Saran : http://$HOST:$PORT/faq/kotak-saran  (umum: /faq/kotak-saran/umum)"
echo "  Status      : http://$HOST:$PORT/status"
echo "  Badge       : http://$HOST:$PORT/tentang-badge"
echo "  Sitemap     : http://$HOST:$PORT/sitemap.xml"

if [ -d "$DIR/terpadu" ]; then
  echo "Subproyek (/terpadu/):"
  while IFS= read -r sub_dir; do
    [ -n "$sub_dir" ] && echo "  http://$HOST:$PORT/terpadu/$sub_dir/"
  done < <(
    find "$DIR/terpadu" -not -path '*/.*' \( -name 'index.php' -o -name 'index.html' \) \
      | sed -E "s#^$DIR/terpadu/##" \
      | sed -E 's#/index\.(php|html)$##' \
      | sort -u
  )
fi

echo "  Worker : ${PHP_CLI_SERVER_WORKERS:-1}"
echo "  S3 Mode: $([ "${UKMI_LOCAL_S3}" = "1" ] && echo "Local simulation (.local-s3/)" || echo "Real S3")"
echo "  Stop   : Ctrl+C"
echo

exec php -d opcache.enable=0 -d opcache.enable_cli=0 -d opcache.validate_timestamps=1 -d opcache.revalidate_freq=0 -S "$HOST:$PORT" -t "$DIR" "$DIR/router.php"
