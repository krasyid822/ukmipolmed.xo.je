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

TMP_REMOTE_IDX="/tmp/prod_storage_index_merge.$$.json"
trap 'rm -f "$TMP_REMOTE_IDX"' EXIT

echo "Mengunduh storage_index.json produksi untuk merge aman..."
lftp -e "
set ftp:ssl-allow yes
set ftp:ssl-protect-data no
set ftp:passive-mode on
set net:timeout 30
set net:max-retries 2
open $FTP_HOST
get $FTP_ROOT/storage_index.json -o $TMP_REMOTE_IDX
bye
" || true

if [ -s "$TMP_REMOTE_IDX" ] && command -v php >/dev/null 2>&1; then
  php -r '
    $remotePath = $argv[1];
    $localPath = $argv[2];
    $remote = json_decode((string) file_get_contents($remotePath), true);
    $local = json_decode((string) file_get_contents($localPath), true);
    if (!is_array($remote) || !isset($remote["objects"]) || !is_array($remote["objects"])) {
      fwrite(STDERR, "Peringatan: storage_index.json remote tidak valid, dilewati.\n");
      exit(0);
    }
    if (!is_array($local) || !isset($local["objects"]) || !is_array($local["objects"])) {
      $local = ["version" => 1, "objects" => []];
    }
    $merged = $remote;
    $added = 0;
    $updated = 0;
    foreach ($local["objects"] as $k => $v) {
      if (!array_key_exists($k, $merged["objects"])) {
        $merged["objects"][$k] = $v;
        $added++;
      } else {
        $lTs = (string) ($v["updated_at"] ?? "");
        $rTs = (string) ($merged["objects"][$k]["updated_at"] ?? "");
        if ($lTs !== "" && strcmp($lTs, $rTs) > 0) {
          $merged["objects"][$k] = $v;
          $updated++;
        }
      }
    }
    $merged["updated_at"] = gmdate("c");
    file_put_contents($localPath, json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    echo "Merge selesai: total=" . count($merged["objects"]) . " (added=$added, updated=$updated)\n";
  ' "$TMP_REMOTE_IDX" "$REPO_DIR/storage_index.json"
fi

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
