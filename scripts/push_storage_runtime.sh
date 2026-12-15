#!/usr/bin/env bash
#
# push_storage_runtime.sh — Upload storage_config.php & storage_index.json ke FTP produksi.
#
set -euo pipefail

FTP_HOST="ftpupload.net"
FTP_ROOT="/ukmipolmed.xo.je/htdocs"
REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if [ -f "$REPO_DIR/.netrc" ]; then
  export HOME="$REPO_DIR"
fi

for f in storage_config.php storage_index.json; do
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
bye
"

echo "Upload selesai: storage_config.php & storage_index.json -> $FTP_ROOT"
