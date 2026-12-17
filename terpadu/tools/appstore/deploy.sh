#!/usr/bin/env bash
# ==============================================================================
# deploy.sh — Deploy Script untuk Subproyek AppStore
# ==============================================================================
# Target kanonik:
#   https://ukmipolmed.my.id/terpadu/tools/appstore/
#   ftp://ftpupload.net/ukmipolmed.xo.je/htdocs/terpadu/tools/appstore/
# ==============================================================================

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

FTP_HOST="ftpupload.net"
FTP_USER="${FTP_USER:-}"
FTP_PASS="${FTP_PASS:-}"

NETRC_FILE=""
if [ -f "$SCRIPT_DIR/.netrc" ]; then
    NETRC_FILE="$SCRIPT_DIR/.netrc"
elif [ -f "$SCRIPT_DIR/../../../.netrc" ]; then
    NETRC_FILE="$SCRIPT_DIR/../../../.netrc"
elif [ -f "$HOME/.netrc" ]; then
    NETRC_FILE="$HOME/.netrc"
fi

if [ -n "$NETRC_FILE" ]; then
    if [ -z "$FTP_USER" ]; then
        FTP_USER=$(awk -v host="$FTP_HOST" '$2 == host { print $4 }' "$NETRC_FILE" || true)
    fi
    if [ -z "$FTP_PASS" ]; then
        FTP_PASS=$(awk -v host="$FTP_HOST" '$2 == host { print $6 }' "$NETRC_FILE" || true)
    fi
fi

FTP_USER="${FTP_USER:-epiz_32661559}"
if [ "$FTP_PASS" = "ISI_PASSWORD_FTP_ANDA_DI_SINI" ]; then
    FTP_PASS=""
fi

REMOTE_DOCROOT="/ukmipolmed.xo.je/htdocs/terpadu/tools/appstore"

echo "=== Memulai Deploy AppStore ==="
echo "Target: ftp://${FTP_HOST}${REMOTE_DOCROOT}/"

# 1. Daftar berkas yang boleh dideploy (exclude berkas dev/lokal/temp)
FILES_TO_DEPLOY=()
while IFS= read -r file; do
    FILES_TO_DEPLOY+=("$file")
done < <(find . -type f \
    ! -path "./.git/*" \
    ! -path "./.deploy*" \
    ! -name "deploy.sh" \
    ! -name "*.md" \
    ! -name ".MY-IDEA.txt" \
    ! -name ".my-idea.txt" \
    ! -name "router.php" \
    ! -name ".netrc" \
    ! -name ".gitignore" \
    ! -name ".htaccess.bak" \
    ! -name "*.tmp" \
    ! -name "*.synup" \
    | sed 's|^\./||' | sort)

echo "Total berkas yang akan diverifikasi: ${#FILES_TO_DEPLOY[@]}"

if [ "${1:-}" = "--dry-run" ]; then
    echo "Mode Dry Run: Berkas yang akan diunggah:"
    for f in "${FILES_TO_DEPLOY[@]}"; do
        echo "  - $f"
    done
    exit 0
fi

if [ -z "$FTP_PASS" ]; then
    echo "PERINGATAN: Kredensial FTP_PASS belum diset."
    echo "Isi password pada file .netrc di folder proyek/root/home, atau jalankan: FTP_PASS='password_anda' ./deploy.sh"
    echo "Gunakan './deploy.sh --dry-run' untuk melihat daftar berkas yang disiapkan."
    exit 1
fi

# 2. Lakukan upload menggunakan lftp mirror
lftp -u "$FTP_USER,$FTP_PASS" "$FTP_HOST" <<EOF
set ftp:ssl-allow yes
set ftp:ssl-protect-data no
set ssl:verify-certificate yes
set net:timeout 30
set net:max-retries 5

mkdir -p $REMOTE_DOCROOT
cd $REMOTE_DOCROOT

mirror -R --parallel=1 \
    --exclude-glob ".git/*" \
    --exclude-glob ".deploy*" \
    --exclude-glob "deploy.sh" \
    --exclude-glob "*.md" \
    --exclude-glob ".MY-IDEA.txt" \
    --exclude-glob ".my-idea.txt" \
    --exclude-glob "router.php" \
    --exclude-glob ".netrc" \
    --exclude-glob ".gitignore" \
    --exclude-glob ".htaccess.bak" \
    --exclude-glob "*.tmp" \
    --exclude-glob "*.synup" \
    ./ $REMOTE_DOCROOT/

bye
EOF

echo "=== Deploy AppStore Berhasil Selesai! ==="
