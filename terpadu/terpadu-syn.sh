#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
LOCAL_GATEWAY="$SCRIPT_DIR/data-gateway.php"
REMOTE_HOST="ftpupload.net"
REMOTE_GATEWAY="/ukmipolmed.xo.je/htdocs/terpadu/data-gateway.php"

DRY_RUN=false
if [[ "${1:-}" == "--dry-run" ]]; then
    DRY_RUN=true
elif [[ -n "${1:-}" ]]; then
    echo "Penggunaan: $0 [--dry-run]" >&2
    exit 1
fi

if [[ ! -f "$LOCAL_GATEWAY" ]]; then
    echo "Error: File tidak ditemukan: $LOCAL_GATEWAY" >&2
    exit 1
fi

if ! command -v lftp >/dev/null 2>&1; then
    echo "Error: lftp tidak terpasang di sistem." >&2
    exit 1
fi

LFTP_CMD="set ssl:verify-certificate no; put \"$LOCAL_GATEWAY\" -o \"$REMOTE_GATEWAY\"; ls -la \"$REMOTE_GATEWAY\"; bye"

if [[ "$DRY_RUN" == true ]]; then
    echo "[DRY-RUN] lftp -e '$LFTP_CMD' $REMOTE_HOST"
    exit 0
fi

echo "Mengunggah $LOCAL_GATEWAY -> ftp://$REMOTE_HOST$REMOTE_GATEWAY ..."
lftp -e "$LFTP_CMD" "$REMOTE_HOST"
echo "Sinkronisasi data-gateway.php selesai."
