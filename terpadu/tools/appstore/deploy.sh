#!/usr/bin/env bash
# Pointer deploy untuk Subproyek AppStore -> mesin utama syn.sh (aturan exclude di .synignore)
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/../../.." && pwd)"

export SYN_PROJECT_NAME="terpadu/tools/appstore"
export SYN_SOURCE_DIR="$SCRIPT_DIR"
export SYN_FTP_ROOT="/ukmipolmed.xo.je/htdocs/terpadu/tools/appstore"

exec "$ROOT_DIR/syn.sh" --ftp-only --no-sub-deploy "$@"
