#!/usr/bin/env bash
#
# push_storage_runtime.sh — Upload file runtime & gateway storage ke FTP produksi.
#
set -euo pipefail

FTP_HOST="ftpupload.net"
FTP_ROOT="/ukmipolmed.xo.je/htdocs"
REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if [ -f "$REPO_DIR/.netrc" ]; then
  export HOME="$REPO_DIR"
  export XDG_DATA_HOME="/tmp"
  export XDG_CACHE_HOME="/tmp"
fi

for f in storage_config.php storage_index.json storage_driver.php terpadu/data-gateway.php; do
  if [ ! -f "$REPO_DIR/$f" ]; then
    echo "File tidak ditemukan: $REPO_DIR/$f" >&2
    exit 1
  fi
done

lftp -e "
set ftp:ssl-allow yes
set ftp:ssl-protect-data no
set ftp:passive-mode on
set net:timeout 60
set net:max-retries 3
set xfer:clobber yes
open $FTP_HOST
put -O $FTP_ROOT $REPO_DIR/storage_config.php
put -O $FTP_ROOT $REPO_DIR/storage_index.json
put -O $FTP_ROOT $REPO_DIR/storage_driver.php
put -O $FTP_ROOT/terpadu $REPO_DIR/terpadu/data-gateway.php
bye
"

echo "Upload selesai -> $FTP_ROOT"
