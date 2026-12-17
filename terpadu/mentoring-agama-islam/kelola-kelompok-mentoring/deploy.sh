#!/usr/bin/env bash
# Pointer deploy untuk Kelola Kelompok Mentoring -> mesin utama syn.sh
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/../../.." && pwd)"

export SYN_PROJECT_NAME="terpadu/mai/mentoring"
export SYN_SOURCE_DIR="$SCRIPT_DIR"
export SYN_FTP_ROOT="/ukmipolmed.xo.je/htdocs/terpadu/mai/mentoring"
export SYN_EXCLUDE_GLOBS=".git/*
.deploy*
.syn_manifest*
storage_secure/*.lock
storage_secure/keystore/*
*.keystore
*.jks
storage_secure/offline_secret.key
storage_secure/pointer_laporan.json
storage_secure/pointer_master.json
storage_secure/bot_queue.json
storage_secure/bot_state.json
storage_secure/bot_feature_status.json
storage_secure/biometric_setup.json
storage_secure/warning_dismissals.json
deploy.sh
*.md
PROGRESS.txt
TEMUAN.txt
.my-idea.txt
clear-cache.php
run-local.sh
router.php
.netrc
.gitignore
cloudflare_worker_redirector.js
manifest-*.webmanifest
public/assets/pwa/*
public/assets/libs/*"

exec "$ROOT_DIR/syn.sh" --ftp-only --no-sub-deploy "$@"
