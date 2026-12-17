#!/usr/bin/env bash
# Pointer deploy untuk Subproyek AppStore -> mesin utama syn.sh
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/../../.." && pwd)"

export SYN_PROJECT_NAME="terpadu/tools/appstore"
export SYN_SOURCE_DIR="$SCRIPT_DIR"
export SYN_FTP_ROOT="/ukmipolmed.xo.je/htdocs/terpadu/tools/appstore"
export SYN_EXCLUDE_GLOBS=".git/*
.deploy*
.syn_manifest*
deploy.sh
*.md
.MY-IDEA.txt
.my-idea.txt
router.php
.netrc
.gitignore
.htaccess.bak
*.tmp
*.synup"

exec "$ROOT_DIR/syn.sh" --ftp-only --no-sub-deploy "$@"
