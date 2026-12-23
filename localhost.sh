#!/usr/bin/env bash
#
# localhost.sh — Jalankan aplikasi untuk uji lokal (HTTP/3 via Caddy + PHP built-in server).
#
# Pemakaian:
#   ./localhost.sh               # default https://localhost:8443/ (HTTP/3 + HTTP/2 + HTTP/1.1)
#   HTTP3=0 ./localhost.sh       # mode lama: http://127.0.0.1:8000/ (plain HTTP via PHP)
#   PORT=9443 ./localhost.sh     # ganti port HTTPS/HTTP3
#   HOST=0.0.0.0 ./localhost.sh  # akses dari perangkat lain di LAN
#   bash localhost.sh            # jika belum chmod +x
#
# Catatan: server bawaan PHP tidak memproses .htaccess; rewrite ditangani
# oleh router.php (blog pretty URL, /admin/, sitemap.xml).
set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
HTTP3="${HTTP3:-auto}"

if ! command -v php >/dev/null 2>&1; then
  echo "PHP tidak ditemukan di PATH. Pasang PHP 8+ dulu." >&2
  exit 1
fi

USE_HTTP3=0
if [ "$HTTP3" = "0" ]; then
  USE_HTTP3=0
elif [ "$HTTP3" = "1" ]; then
  if ! command -v caddy >/dev/null 2>&1; then
    echo "Caddy tidak ditemukan di PATH. Pasang caddy atau jalankan dengan HTTP3=0." >&2
    exit 1
  fi
  USE_HTTP3=1
else
  if command -v caddy >/dev/null 2>&1; then
    USE_HTTP3=1
  else
    echo "Peringatan: caddy tidak ditemukan di PATH; fallback ke HTTP/1.1 (php -S)." >&2
    USE_HTTP3=0
  fi
fi

# Server bawaan PHP hanya punya satu worker secara default, sehingga satu
# request lambat (S3/lock) menahan semua request lain — termasuk aset CSS/JS —
# dan terasa seperti server macet. Aktifkan beberapa worker di Linux/macOS.
if [ -z "${PHP_CLI_SERVER_WORKERS:-}" ] && [ "$(uname -s)" != "Windows_NT" ]; then
  PHP_CLI_SERVER_WORKERS=8
fi
export PHP_CLI_SERVER_WORKERS
export UKMI_LOCAL_S3="${UKMI_LOCAL_S3:-1}"

if [ ! -f "$DIR/data.json" ]; then
  echo "Peringatan: data.json tidak ada. Beberapa fitur butuh data (buat dari default.json bila perlu)." >&2
fi

cleanup_port() {
  local proto="$1"
  local target_port="$2"
  if command -v lsof >/dev/null 2>&1; then
    local old_pid
    old_pid=$(lsof -ti "${proto}:${target_port}" 2>/dev/null || true)
    if [ -n "$old_pid" ]; then
      echo "Menghentikan proses lama di ${proto^^} port ${target_port} (PID: ${old_pid})..."
      kill $old_pid 2>/dev/null || true
      sleep 1
    fi
  fi
}

print_urls() {
  local scheme="$1"
  local host="$2"
  local port="$3"
  echo "== Uji lokal UKMI POLMED =="
  echo "Subsistem Utama:"
  echo "  Home        : $scheme://$host:$port/"
  echo "  Blog        : $scheme://$host:$port/blog  (pretty: /blog/<slug>, /blog/arsip)"
  echo "  Admin       : $scheme://$host:$port/admin  (login: /login)"
  echo "  Menulis     : $scheme://$host:$port/menulis  (panel penulis)"
  echo "  Penulis     : $scheme://$host:$port/penulis  (profil: /penulis/<username>)"
  echo "  Asesmen     : $scheme://$host:$port/asesmen"
  echo "  FAQ         : $scheme://$host:$port/faq"
  echo "  Kotak Saran : $scheme://$host:$port/faq/kotak-saran  (umum: /faq/kotak-saran/umum)"
  echo "  Status      : $scheme://$host:$port/status"
  echo "  Badge       : $scheme://$host:$port/tentang-badge"
  echo "  Sitemap     : $scheme://$host:$port/sitemap.xml"

  if [ -d "$DIR/terpadu" ]; then
    echo "Subproyek (/terpadu/):"
    while IFS= read -r sub_dir; do
      [ -n "$sub_dir" ] && echo "  $scheme://$host:$port/terpadu/$sub_dir/"
    done < <(
      find "$DIR/terpadu" -not -path '*/.*' \( -name 'index.php' -o -name 'index.html' \) \
        | sed -E "s#^$DIR/terpadu/##" \
        | sed -E 's#/index\.(php|html)$##' \
        | sort -u
    )
  fi
}

if [ "$USE_HTTP3" = "0" ]; then
  HOST="${HOST:-127.0.0.1}"
  PORT="${PORT:-8000}"

  cleanup_port tcp "$PORT"
  pkill -f "php .*-S .*:${PORT}.*router.php" 2>/dev/null || true

  print_urls "http" "$HOST" "$PORT"
  echo "  Protokol: HTTP/1.1 (PHP built-in server)"
  echo "  Worker  : ${PHP_CLI_SERVER_WORKERS:-1}"
  echo "  S3 Mode : $([ "${UKMI_LOCAL_S3}" = "1" ] && echo "Local simulation (.local-s3/)" || echo "Real S3")"
  echo "  Stop    : Ctrl+C"
  echo

  exec php -d display_errors=1 -d display_startup_errors=1 -d error_reporting=E_ALL -d log_errors=1 -d opcache.enable=0 -d opcache.enable_cli=0 -d opcache.validate_timestamps=1 -d opcache.revalidate_freq=0 -S "$HOST:$PORT" -t "$DIR" "$DIR/router.php"
fi

HOST="${HOST:-localhost}"
PORT="${PORT:-8443}"
PHP_PORT="${PHP_PORT:-8000}"
if [ "$PHP_PORT" = "$PORT" ]; then
  PHP_PORT=$((PORT + 1))
fi

CERT_DIR="$DIR/.local-certs"
CERT_FILE="$CERT_DIR/localhost+2.pem"
KEY_FILE="$CERT_DIR/localhost+2-key.pem"
CADDYFILE="$CERT_DIR/Caddyfile"
mkdir -p "$CERT_DIR"

TLS_LINE=""
if [ -f "$CERT_FILE" ] && [ -f "$KEY_FILE" ]; then
  TLS_LINE="tls \"$CERT_FILE\" \"$KEY_FILE\""
elif command -v mkcert >/dev/null 2>&1; then
  echo "Membuat sertifikat TLS lokal dengan mkcert di $CERT_DIR ..."
  mkcert -cert-file "$CERT_FILE" -key-file "$KEY_FILE" localhost 127.0.0.1 ::1
  echo "Catatan: Jika browser belum mempercayai sertifikat, jalankan 'mkcert -install' sekali."
  TLS_LINE="tls \"$CERT_FILE\" \"$KEY_FILE\""
else
  echo "Peringatan: mkcert tidak ditemukan; menggunakan 'tls internal' dari Caddy." >&2
  TLS_LINE="tls internal"
fi

cleanup_port tcp "$PORT"
cleanup_port udp "$PORT"
cleanup_port tcp "$PHP_PORT"
pkill -f "php .*-S .*:${PHP_PORT}.*router.php" 2>/dev/null || true

if [ "$HOST" = "0.0.0.0" ]; then
  SITE_ADDR=":${PORT}"
elif [ "$HOST" = "127.0.0.1" ]; then
  SITE_ADDR="https://127.0.0.1:${PORT}"
else
  SITE_ADDR="https://${HOST}:${PORT}, https://127.0.0.1:${PORT}"
fi

cat > "$CADDYFILE" <<EOF
{
	admin off
	auto_https disable_redirects
}

$SITE_ADDR {
	$TLS_LINE
	reverse_proxy 127.0.0.1:$PHP_PORT {
		header_up X-Forwarded-Proto https
	}
}
EOF

PHP_PID=""
cleanup_all() {
  if [ -n "$PHP_PID" ] && kill -0 "$PHP_PID" 2>/dev/null; then
    kill "$PHP_PID" 2>/dev/null || true
    wait "$PHP_PID" 2>/dev/null || true
  fi
}
trap cleanup_all EXIT INT TERM

php -d display_errors=1 -d display_startup_errors=1 -d error_reporting=E_ALL -d log_errors=1 -d opcache.enable=0 -d opcache.enable_cli=0 -d opcache.validate_timestamps=1 -d opcache.revalidate_freq=0 -S "127.0.0.1:$PHP_PORT" -t "$DIR" "$DIR/router.php" >>"$DIR/localhost-php.log" 2>&1 &
PHP_PID=$!

print_urls "https" "$HOST" "$PORT"
echo "  Protokol: HTTP/3 (QUIC/UDP) + HTTP/2 + HTTP/1.1 via Caddy -> PHP 127.0.0.1:$PHP_PORT"
echo "  Browser : brave --enable-quic --quic-version=h3 --origin-to-force-quic-on=$HOST:$PORT"
echo "  Fallback: HTTP3=0 ./localhost.sh"
echo "  Worker  : ${PHP_CLI_SERVER_WORKERS:-1}"
echo "  Debug   : display_errors=1, log PHP: localhost-php.log"
echo "  S3 Mode : $([ "${UKMI_LOCAL_S3}" = "1" ] && echo "Local simulation (.local-s3/)" || echo "Real S3")"
echo "  Stop    : Ctrl+C"
echo

caddy run --config "$CADDYFILE" --adapter caddyfile
