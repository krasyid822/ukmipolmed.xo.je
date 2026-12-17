#!/usr/bin/env bash
# Pointer deploy untuk file bersama di terpadu/ -> mesin utama syn.sh
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"

export SYN_PROJECT_NAME="terpadu/data-gateway"
export SYN_SOURCE_DIR="$SCRIPT_DIR"
export SYN_FTP_ROOT="/ukmipolmed.xo.je/htdocs/terpadu"
export SYN_MANIFEST="$SCRIPT_DIR/.syn_manifest_gateway"
export SYN_ONLY_FILES="data-gateway.php,tools/loading-overlay-logo.svg"

exec "$ROOT_DIR/syn.sh" --ftp-only --no-sub-deploy "$@"
