#!/usr/bin/env bash
#
# syn.sh — Sinkronisasi DUA ARAH FTP (ukmipolmed.xo.je) <-> GitHub.
#
# Deploy push memakai MANIFEST SHA1 lokal (.syn_manifest):
#   - Bandingkan sha1 tiap file lokal vs manifest (hasil deploy terakhir).
#   - Hanya file yang BERUBAH yang di-upload (tanpa `ls` remote yang lambat/flaky).
#   - Upload ke <file>.synup, verifikasi ukuran (tolak 0B/separuh), lalu rename atomik.
#   - File yang gagal: fallback gzip+upload (.gz.synup -> verifikasi -> rename .gz) -> gz_restore.
#   - Tampilan TUI realtime (progress, kecepatan KB/s, status koneksi sekuensial/paralel).
#
# Penggunaan:
#   ./syn.sh                  # push: deploy(file berubah) + commit/push GitHub
#   ./syn.sh --fetch          # sinkronkan file APP (kode) dari FTP -> lokal (tanpa data runtime/.uploads)
#   ./syn.sh --init-manifest  # tandai semua file lokal sebagai "sudah ter-deploy"
#   ./syn.sh --push           # push eksplisit (default)
#   ./syn.sh --git-only       # hanya git (add/commit/push)
#   ./syn.sh --ftp-only       # hanya ftp
#   ./syn.sh --verify         # wajib verifikasi file di FTP (gagal jika FTP tak terjangkau)
#   ./syn.sh --no-verify      # lewati pengecekan nlist FTP (default: aktif, mode cepat)
#   ./syn.sh -j N|--jobs N    # jumlah koneksi FTP paralel (default: 2, aman < batas 3 koneksi InfinityFree)
#   ./syn.sh --parallel N     # alias untuk --jobs N
#   ./syn.sh --retries N      # jumlah percobaan per file (default: 2)
#   ./syn.sh --slow-threshold KB  # ambang lambat (KB/s) untuk mode adaptif (default: 20)
#   ./syn.sh --crit-threshold KB  # ambang kritis (KB/s) untuk henti transfer lambat (default: 10)
#   ./syn.sh --crit-seconds SEC   # durasi kritis (detik) sebelum abort file (default: 10)
#   ./syn.sh --bundle-min N       # minimal sisa file untuk 1x arsip bundle saat lambat (default: 5)
#   ./syn.sh --no-tui         # paksa mode log baris biasa (non-TUI)
#   ./syn.sh --dry-run        # pratinjau (tidak mengubah apa pun)
#   ./syn.sh -h|--help        # bantuan
#
set -euo pipefail

FTP_HOST="ftpupload.net"
FTP_ROOT="${SYN_FTP_ROOT:-/ukmipolmed.xo.je/htdocs}"
REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SOURCE_DIR="${SYN_SOURCE_DIR:-$REPO_DIR}"
MANIFEST="${SYN_MANIFEST:-$SOURCE_DIR/.syn_manifest}"
PROJECT_NAME="${SYN_PROJECT_NAME:-ukmipolmed.xo.je}"
RESTORE_URL="https://ukmipolmed.my.id/gz_restore"
RESTORE_KEY="${UKMI_MAINTENANCE_KEY:-}"
if [ -z "$RESTORE_KEY" ] && [ -f "$REPO_DIR/s3_config.php" ] && command -v php >/dev/null 2>&1; then
  RESTORE_KEY=$(php -r '$c = @include $argv[1]; if (is_array($c) && !empty($c["maintenance_key"])) echo $c["maintenance_key"];' "$REPO_DIR/s3_config.php" 2>/dev/null || true)
fi

MODE="push"; DO_GIT=1; DO_FTP=1; DO_SUB_DEPLOY="${DO_SUB_DEPLOY:-1}"; DRY_RUN=0; INIT_MANIFEST=0; VERIFY_REMOTE=0; STRICT_VERIFY=0
JOBS="${SYN_JOBS:-2}"
RETRIES="${SYN_RETRIES:-2}"
SLOW_THRESHOLD="${SYN_SLOW_THRESHOLD:-20}"
CRIT_THRESHOLD="${SYN_CRIT_THRESHOLD:-10}"
CRIT_SECONDS="${SYN_CRIT_SECONDS:-10}"
BUNDLE_MIN="${SYN_BUNDLE_MIN:-5}"
NO_TUI=0

usage() { sed -n '2,32p' "$0" | sed 's/^# \{0,1\}//'; }
while [ "$#" -gt 0 ]; do
  arg="$1"
  case "$arg" in
    --push) MODE="push" ;;
    --fetch) MODE="fetch" ;;
    --init-manifest) INIT_MANIFEST=1 ;;
    --git-only) DO_FTP=0 ;;
    --ftp-only) DO_GIT=0 ;;
    --verify|--sync-missing) VERIFY_REMOTE=1; STRICT_VERIFY=1 ;;
    --no-verify|--fast) VERIFY_REMOTE=0; STRICT_VERIFY=0 ;;
    --no-sub-deploy) DO_SUB_DEPLOY=0 ;;
    --dry-run) DRY_RUN=1 ;;
    --no-tui) NO_TUI=1 ;;
    -j|--jobs|--parallel)
      shift
      [ "$#" -gt 0 ] || { echo "Opsi $arg membutuhkan angka" >&2; exit 1; }
      JOBS="$1"
      ;;
    --jobs=*|--parallel=*)
      JOBS="${arg#*=}"
      ;;
    --retries)
      shift
      [ "$#" -gt 0 ] || { echo "Opsi $arg membutuhkan angka" >&2; exit 1; }
      RETRIES="$1"
      ;;
    --retries=*)
      RETRIES="${arg#*=}"
      ;;
    --slow-threshold)
      shift; [ "$#" -gt 0 ] || { echo "Opsi $arg membutuhkan angka" >&2; exit 1; }
      SLOW_THRESHOLD="$1"
      ;;
    --slow-threshold=*) SLOW_THRESHOLD="${arg#*=}" ;;
    --crit-threshold)
      shift; [ "$#" -gt 0 ] || { echo "Opsi $arg membutuhkan angka" >&2; exit 1; }
      CRIT_THRESHOLD="$1"
      ;;
    --crit-threshold=*) CRIT_THRESHOLD="${arg#*=}" ;;
    --crit-seconds)
      shift; [ "$#" -gt 0 ] || { echo "Opsi $arg membutuhkan angka" >&2; exit 1; }
      CRIT_SECONDS="$1"
      ;;
    --crit-seconds=*) CRIT_SECONDS="${arg#*=}" ;;
    --bundle-min)
      shift; [ "$#" -gt 0 ] || { echo "Opsi $arg membutuhkan angka" >&2; exit 1; }
      BUNDLE_MIN="$1"
      ;;
    --bundle-min=*) BUNDLE_MIN="${arg#*=}" ;;
    -h|--help) usage; exit 0 ;;
    *) echo "Opsi tidak dikenal: $arg" >&2; usage; exit 1 ;;
  esac
  shift
done

if ! [[ "$JOBS" =~ ^[0-9]+$ ]] || [ "$JOBS" -lt 1 ]; then
  echo "Nilai --jobs harus bilangan bulat >= 1: $JOBS" >&2; exit 1
fi
if ! [[ "$RETRIES" =~ ^[0-9]+$ ]] || [ "$RETRIES" -lt 1 ]; then
  echo "Nilai --retries harus bilangan bulat >= 1: $RETRIES" >&2; exit 1
fi

log()  { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
ok()   { printf '\033[1;32m ✓\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m ⚠\033[0m %s\n' "$*"; }
die()  { printf '\033[1;31m ✗ %s\033[0m\n' "$*" >&2; exit 1; }

cd "$REPO_DIR"

if [ "${SYN_LOCK_HELD:-0}" != "1" ] && command -v flock >/dev/null 2>&1; then
  exec 9>"/tmp/ukmipolmed_syn.lock"
  if ! flock -n 9; then
    die "syn.sh sedang berjalan di proses lain (/tmp/ukmipolmed_syn.lock)"
  fi
  export SYN_LOCK_HELD=1
fi

lftp_header() {
  echo "set ftp:ssl-allow yes"
  echo "set ftp:ssl-protect-data no"
  echo "set ssl:verify-certificate yes"
}

check_ftp_reachable() {
  [ "$DRY_RUN" = 1 ] && return 0
  [ "$INIT_MANIFEST" = 1 ] && return 0
  if ! timeout 5 bash -c 'exec 3<>/dev/tcp/$1/21' _ "$FTP_HOST" 2>/dev/null; then
    die "Tidak dapat terhubung ke $FTP_HOST:21 (timeout 5 detik). Kemungkinan tidak ada akses jaringan atau berjalan di dalam sandbox."
  fi
}

do_git() {
  log "Git: add / commit / push GitHub"
  if [ "$DRY_RUN" = 1 ]; then echo "  [dry-run] git add -A && git commit && git push origin main"; return; fi
  git add -A
  if git diff --cached --quiet; then ok "Tidak ada perubahan untuk di-commit"
  else git commit -m "Sync $(date '+%Y-%m-%d %H:%M')" >/dev/null; ok "Commit dibuat"; fi
  if git push origin main; then ok "Push GitHub berhasil"; else die "Push GitHub gagal"; fi
}

do_ftp_push() {
  command -v python3 >/dev/null 2>&1 || die "python3 tidak ditemukan"
  check_ftp_reachable

  export SYN_FTP_HOST="$FTP_HOST"
  export SYN_FTP_ROOT="$FTP_ROOT"
  export SYN_REPO_DIR="$REPO_DIR"
  export SYN_SOURCE_DIR="$SOURCE_DIR"
  export SYN_MANIFEST="$MANIFEST"
  export SYN_PROJECT_NAME="$PROJECT_NAME"
  export SYN_ONLY_FILES="${SYN_ONLY_FILES:-}"
  export SYN_EXCLUDE_GLOBS="${SYN_EXCLUDE_GLOBS:-}"
  export SYN_RESTORE_URL="$RESTORE_URL"
  export SYN_RESTORE_KEY="$RESTORE_KEY"
  export SYN_JOBS="$JOBS"
  export SYN_RETRIES="$RETRIES"
  export SYN_SLOW_THRESHOLD="$SLOW_THRESHOLD"
  export SYN_CRIT_THRESHOLD="$CRIT_THRESHOLD"
  export SYN_CRIT_SECONDS="$CRIT_SECONDS"
  export SYN_BUNDLE_MIN="$BUNDLE_MIN"
  export SYN_DRY_RUN="$DRY_RUN"
  export SYN_INIT_MANIFEST="$INIT_MANIFEST"
  export SYN_VERIFY_REMOTE="$VERIFY_REMOTE"
  export SYN_STRICT_VERIFY="$STRICT_VERIFY"
  export SYN_NO_TUI="$NO_TUI"

  python3 - <<'PYEOF'
import base64
import fnmatch
import ftplib
import gzip
import hashlib
import io
import json
import netrc
import os
import queue
import secrets
import shutil
import signal
import ssl
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
from collections import deque

FTP_HOST = os.environ["SYN_FTP_HOST"]
FTP_ROOT = os.environ["SYN_FTP_ROOT"].rstrip("/")
DOCROOT_BASE = "/ukmipolmed.xo.je/htdocs"
REPO_DIR = os.environ["SYN_REPO_DIR"]
SOURCE_DIR = os.environ.get("SYN_SOURCE_DIR", REPO_DIR)
MANIFEST = os.environ["SYN_MANIFEST"]
PROJECT_NAME = os.environ.get("SYN_PROJECT_NAME", "ukmipolmed.xo.je")
ONLY_FILES = [x.strip() for x in os.environ.get("SYN_ONLY_FILES", "").replace(",", "\n").splitlines() if x.strip()]
EXCLUDE_GLOBS = [x.strip() for x in os.environ.get("SYN_EXCLUDE_GLOBS", "").splitlines() if x.strip()]
RESTORE_URL = os.environ["SYN_RESTORE_URL"]
RESTORE_KEY = os.environ.get("SYN_RESTORE_KEY", "")
JOBS = int(os.environ.get("SYN_JOBS", "1"))
RETRIES = int(os.environ.get("SYN_RETRIES", "1"))
SLOW_THRESHOLD_BPS = int(os.environ.get("SYN_SLOW_THRESHOLD", "20")) * 1024
CRIT_THRESHOLD_BPS = int(os.environ.get("SYN_CRIT_THRESHOLD", "10")) * 1024
CRIT_SECONDS = float(os.environ.get("SYN_CRIT_SECONDS", "10"))
BUNDLE_MIN = int(os.environ.get("SYN_BUNDLE_MIN", "5"))
DRY_RUN = os.environ.get("SYN_DRY_RUN", "0") == "1"
INIT_MANIFEST = os.environ.get("SYN_INIT_MANIFEST", "0") == "1"
VERIFY_REMOTE = os.environ.get("SYN_VERIFY_REMOTE", "1") == "1"
STRICT_VERIFY = os.environ.get("SYN_STRICT_VERIFY", "0") == "1"
NO_TUI = os.environ.get("SYN_NO_TUI", "0") == "1"

def fmt_bytes(n):
    n = float(max(0, n))
    for unit in ("B", "KB", "MB", "GB"):
        if n < 1024.0 or unit == "GB":
            return f"{int(n)}B" if unit == "B" else f"{n:.1f}{unit}"
        n /= 1024.0
    return f"{n:.1f}GB"


def fmt_speed(bps):
    if bps <= 0:
        return "0 B/s"
    return f"{fmt_bytes(bps)}/s"


def fmt_eta(secs):
    if secs < 0 or secs > 86400:
        return "--:--"
    m, s = divmod(int(secs), 60)
    h, m = divmod(m, 60)
    return f"{h:d}:{m:02d}:{s:02d}" if h else f"{m:02d}:{s:02d}"


def docroot_rel(rel):
    if FTP_ROOT.startswith(DOCROOT_BASE + "/"):
        prefix = FTP_ROOT[len(DOCROOT_BASE) + 1:].strip("/")
        return f"{prefix}/{rel}" if prefix else rel
    return rel


def load_ignore_patterns(project_name):
    patterns = list(EXCLUDE_GLOBS)
    ignore_file = os.path.join(REPO_DIR, ".synignore")
    if not os.path.isfile(ignore_file):
        return patterns
    section = None
    with open(ignore_file, "r", encoding="utf-8") as f:
        for raw in f:
            line = raw.strip()
            if not line or line.startswith("#"):
                continue
            if line.startswith("[") and line.endswith("]"):
                section = line[1:-1].strip()
                continue
            if section in ("global", project_name):
                patterns.append(line)
    return patterns


def is_ignored(rel, patterns):
    base = os.path.basename(rel)
    for pat in patterns:
        if fnmatch.fnmatch(rel, pat) or fnmatch.fnmatch(base, pat):
            return True
    return False


def is_dir_pruned(dir_rel, patterns):
    for pat in patterns:
        p = pat[:-2] if pat.endswith("/*") else pat
        if fnmatch.fnmatch(dir_rel, p) or fnmatch.fnmatch(os.path.basename(dir_rel), p):
            return True
    return False


def list_local_files():
    if ONLY_FILES:
        return [r for r in ONLY_FILES if os.path.isfile(os.path.join(SOURCE_DIR, r))]
    patterns = load_ignore_patterns(PROJECT_NAME)
    files = []
    for root, dirs, filenames in os.walk(SOURCE_DIR):
        rel_root = os.path.relpath(root, SOURCE_DIR).replace(os.sep, "/")
        kept_dirs = []
        for d in sorted(dirs):
            d_rel = d if rel_root == "." else f"{rel_root}/{d}"
            if not is_dir_pruned(d_rel, patterns):
                kept_dirs.append(d)
        dirs[:] = kept_dirs
        for fn in sorted(filenames):
            full = os.path.join(root, fn)
            rel = os.path.relpath(full, SOURCE_DIR).replace(os.sep, "/")
            if is_ignored(rel, patterns):
                continue
            files.append(rel)
    return files


def sha1_file(path):
    h = hashlib.sha1()
    with open(path, "rb") as f:
        while True:
            chunk = f.read(65536)
            if not chunk:
                break
            h.update(chunk)
    return h.hexdigest()


def load_manifest():
    m = {}
    if os.path.isfile(MANIFEST):
        with open(MANIFEST, "r", encoding="utf-8", errors="replace") as f:
            for line in f:
                line = line.rstrip("\n")
                if not line:
                    continue
                parts = line.split("\t", 1)
                if len(parts) == 2 and parts[0]:
                    m[parts[0]] = parts[1]
    return m


def save_manifest(files, m):
    tmp = MANIFEST + ".tmp"
    with open(tmp, "w", encoding="utf-8") as f:
        for rel in files:
            if rel in m and m[rel]:
                f.write(f"{rel}\t{m[rel]}\n")
    os.replace(tmp, MANIFEST)


def get_ftp_credentials():
    user = os.environ.get("FTP_USER", "")
    passwd = os.environ.get("FTP_PASS", "")
    if user and passwd:
        return user, passwd
    for nc_path in (
        os.path.join(SOURCE_DIR, ".netrc"),
        os.path.join(REPO_DIR, ".netrc"),
        os.path.expanduser("~/.netrc"),
    ):
        if os.path.isfile(nc_path):
            try:
                nc = netrc.netrc(nc_path)
                auth = nc.authenticators(FTP_HOST)
                if auth:
                    return auth[0], auth[2]
            except Exception:
                pass
    raise RuntimeError(f"Kredensial FTP untuk {FTP_HOST} tidak ditemukan di ~/.netrc atau FTP_USER/FTP_PASS")


def open_ftp(timeout=60):
    user, passwd = get_ftp_credentials()
    ctx = ssl.create_default_context()
    ftp = ftplib.FTP_TLS(context=ctx, timeout=timeout)
    ftp.connect(FTP_HOST, 21, timeout=timeout)
    ftp.auth()
    ftp.login(user, passwd)
    ftp.prot_c()
    ftp.set_pasv(True)
    return ftp


def ensure_remote_dirs(ftp, rel_dirs, known_dirs):
    for d in rel_dirs:
        if not d or d == "." or d in known_dirs:
            continue
        parts = d.split("/")
        cur = FTP_ROOT
        for p in parts:
            cur = f"{cur}/{p}"
            if cur in known_dirs:
                continue
            try:
                ftp.mkd(cur)
            except ftplib.error_perm as e:
                msg = str(e)
                if not msg.startswith("550"):
                    raise
            known_dirs.add(cur)
        known_dirs.add(d)


def get_remote_size(ftp, remote_path):
    try:
        sz = ftp.size(remote_path)
        if sz is not None:
            return int(sz)
    except Exception:
        pass
    lines = []
    try:
        ftp.dir(remote_path, lines.append)
    except Exception:
        return None
    for line in lines:
        parts = line.split()
        if len(parts) >= 5 and parts[0].startswith("-"):
            try:
                return int(parts[4])
            except ValueError:
                pass
    return None


def safe_delete(ftp, remote_path):
    try:
        ftp.delete(remote_path)
    except Exception:
        pass


def fetch_remote_files(dirs):
    ftp = open_ftp(timeout=60)
    remote = set()
    try:
        for d in dirs:
            target = FTP_ROOT if d == "." else f"{FTP_ROOT}/{d}"
            try:
                entries = ftp.nlst(target)
            except ftplib.error_perm:
                continue
            for entry in entries:
                entry = entry.strip("\r\n")
                if not entry:
                    continue
                if entry.startswith(FTP_ROOT + "/"):
                    rel = entry[len(FTP_ROOT) + 1:]
                elif entry.startswith("/"):
                    rel = entry.lstrip("/")
                else:
                    rel = entry if d == "." else f"{d}/{entry}"
                if rel in (".", "..") or rel.endswith(("/.", "/..")):
                    continue
                remote.add(rel)
    finally:
        try:
            ftp.quit()
        except Exception:
            pass
    return remote


class TUI:
    def __init__(self, total_files, total_bytes, jobs, mode_label):
        self.total_files = total_files
        self.total_bytes = total_bytes
        self.jobs = jobs
        self.mode_label = mode_label
        self.use_tui = sys.stdout.isatty() and not NO_TUI
        self.lock = threading.Lock()
        self.start_time = time.monotonic()
        self.done_files = 0
        self.ok_files = 0
        self.fallback_files = 0
        self.fail_files = 0
        self.bytes_committed = 0
        self.workers = {}
        for i in range(1, jobs + 1):
            self.workers[i] = {
                "file": "-",
                "phase": "idle",
                "sent": 0,
                "size": 0,
                "speed": 0.0,
            }
        self.logs = deque(maxlen=200)
        self.slow_mode = False
        self.local_net_slow = False
        self.local_net_bps = 0.0
        self.stop_event = threading.Event()
        self._thread = None
        self._entered = False

    def conn_label(self):
        if self.jobs > 1:
            return f"Paralel ({self.jobs} koneksi)"
        return "Sekuensial (1 koneksi)"

    def log(self, level, msg):
        ts = time.strftime("%H:%M:%S")
        with self.lock:
            self.logs.append((ts, level, msg))
            if not self.use_tui:
                prefix = {"ok": "\033[1;32m ✓\033[0m", "warn": "\033[1;33m ⚠\033[0m", "err": "\033[1;31m ✗\033[0m"}.get(level, "\033[1;34m==>\033[0m")
                sys.stdout.write(f"[{ts}] {prefix} {msg}\n")
                sys.stdout.flush()

    def set_worker(self, wid, file_rel, phase, sent=0, size=0, speed=0.0):
        with self.lock:
            self.workers[wid] = {
                "file": file_rel,
                "phase": phase,
                "sent": sent,
                "size": size,
                "speed": speed,
            }

    def mark_done(self, status, file_size):
        with self.lock:
            self.done_files += 1
            self.bytes_committed += max(0, file_size)
            if status == "ok":
                self.ok_files += 1
            elif status == "fallback":
                self.fallback_files += 1
            else:
                self.fail_files += 1

    def start(self):
        if not self.use_tui:
            retry_lbl = "1x (tanpa retry)" if RETRIES == 1 else f"{RETRIES}x"
            self.log("info", f"[{PROJECT_NAME}] Mode: {self.mode_label} | Koneksi: {self.conn_label()} | Percobaan: {retry_lbl} | Target: {FTP_HOST}{FTP_ROOT}")
            return
        sys.stdout.write("\033[?1049h\033[?25l")
        sys.stdout.flush()
        self._entered = True
        self._thread = threading.Thread(target=self._loop, daemon=True)
        self._thread.start()

    def stop(self):
        self.stop_event.set()
        if self._thread:
            self._thread.join(timeout=1.0)
        if self._entered:
            sys.stdout.write("\033[?25h\033[?1049l")
            sys.stdout.flush()
            self._entered = False

    def _loop(self):
        while not self.stop_event.is_set():
            self.render()
            self.stop_event.wait(0.15)

    def render_frame(self, cols, rows):
        with self.lock:
            elapsed = max(0.001, time.monotonic() - self.start_time)
            inflight_sent = sum(w["sent"] for w in self.workers.values() if w["phase"] == "upload")
            total_sent = min(self.total_bytes, self.bytes_committed + inflight_sent)
            agg_speed = sum(w["speed"] for w in self.workers.values())
            avg_speed = total_sent / elapsed
            eta = (self.total_bytes - total_sent) / avg_speed if avg_speed > 0 else -1

            pct = (self.done_files / self.total_files * 100.0) if self.total_files > 0 else 100.0
            bar_w = max(10, min(36, cols - 48))
            filled = int(bar_w * pct / 100.0)
            bar = "█" * filled + "░" * (bar_w - filled)

            lines = []
            sep = "─" * max(20, cols)
            retry_lbl = "1x (tanpa retry)" if RETRIES == 1 else f"{RETRIES}x"
            adapt_lbl = ""
            if self.slow_mode:
                adapt_lbl = "  |  \033[33m[ADAPTIF: LAMBAT -> SEKUENSIAL+KOMPRESI]\033[0m"
            elif self.local_net_slow:
                adapt_lbl = f"  |  \033[33m[⚠ Koneksi internet lokal lambat ({fmt_speed(self.local_net_bps)}) — tetap lanjut normal]\033[0m"
            title = f" SYN.SH [{PROJECT_NAME}]  |  {self.mode_label}  |  Koneksi: {self.conn_label()}  |  Percobaan: {retry_lbl} "
            lines.append(f"\033[1;36m{title[:cols]}\033[0m{adapt_lbl}")
            lines.append(f"\033[2mTarget: ftp://{FTP_HOST}{FTP_ROOT}\033[0m"[:cols])
            lines.append(f"\033[2m{sep}\033[0m")
            lines.append(
                f"Progress: [{bar}] {pct:5.1f}% ({self.done_files}/{self.total_files} file) "
                f"| {fmt_bytes(total_sent)}/{fmt_bytes(self.total_bytes)} "
                f"| {fmt_speed(agg_speed)} | ETA {fmt_eta(eta)}"[:cols]
            )
            lines.append(
                f"Status  : \033[32m✓ {self.ok_files} ok\033[0m  "
                f"\033[33m↻ {self.fallback_files} fallback\033[0m  "
                f"\033[31m✗ {self.fail_files} gagal\033[0m"
            )
            lines.append(f"\033[2m{sep}\033[0m")
            lines.append("\033[1mWorker Aktif:\033[0m")

            for wid in sorted(self.workers):
                w = self.workers[wid]
                f_disp = w["file"]
                if len(f_disp) > 34:
                    f_disp = "..." + f_disp[-31:]
                wpct = (w["sent"] / w["size"] * 100.0) if w["size"] > 0 else 0.0
                wbar_w = 12
                wfill = int(wbar_w * min(100.0, wpct) / 100.0)
                wbar = "▓" * wfill + "░" * (wbar_w - wfill)
                lines.append(
                    f"  [W{wid}] {f_disp:<34} [{wbar}] {wpct:5.1f}% "
                    f"{fmt_bytes(w['sent']):>7}/{fmt_bytes(w['size']):<7} "
                    f"{fmt_speed(w['speed']):>10}  ({w['phase']})"[:cols]
                )

            lines.append(f"\033[2m{sep}\033[0m")
            lines.append("\033[1mLog Realtime:\033[0m")
            avail_log_rows = max(3, rows - len(lines) - 1)
            recent = list(self.logs)[-avail_log_rows:]
            for ts, lvl, msg in recent:
                color = {"ok": "\033[32m", "warn": "\033[33m", "err": "\033[31m"}.get(lvl, "\033[36m")
                lines.append(f"  \033[2m{ts}\033[0m {color}{msg}\033[0m"[:cols + 16])

            return "\033[H\033[J" + "\n".join(lines[:rows])

    def render(self):
        sz = shutil.get_terminal_size((100, 30))
        frame = self.render_frame(sz.columns, sz.lines)
        sys.stdout.write(frame)
        sys.stdout.flush()


class SlowTransferError(RuntimeError):
    pass


PROBE_URLS = [
    "https://speed.cloudflare.com/__down?bytes=300000",
    "https://httpbin.org/bytes/300000",
]


def probe_local_internet_speed(timeout=8):
    for url in PROBE_URLS:
        try:
            req = urllib.request.Request(url, headers={"User-Agent": "syn.sh-probe/1.0"})
            t0 = time.monotonic()
            total = 0
            with urllib.request.urlopen(req, timeout=timeout) as resp:
                while True:
                    chunk = resp.read(32768)
                    if not chunk:
                        break
                    total += len(chunk)
            dt = max(0.001, time.monotonic() - t0)
            if total > 0:
                return total / dt
        except Exception:
            continue
    return 0.0


def upload_stream_verified(ftp, local_path, remote_tmp, remote_target, local_size, tui, wid, rel, phase_label, monitor_speed=True, on_slow=None, is_fup_confirmed=None):
    sent = 0
    t0 = time.monotonic()
    last_ui = t0
    crit_since = None

    with open(local_path, "rb") as f:
        def callback(chunk):
            nonlocal sent, last_ui, crit_since
            sent += len(chunk)
            now = time.monotonic()
            dt = max(0.001, now - t0)
            spd = sent / dt
            if now - last_ui >= 0.12 or sent == local_size:
                tui.set_worker(wid, rel, phase_label, sent, local_size, spd)
                last_ui = now
            if monitor_speed and dt >= 3.0:
                if SLOW_THRESHOLD_BPS > 0 and spd < SLOW_THRESHOLD_BPS and on_slow is not None:
                    on_slow(spd)
                if CRIT_THRESHOLD_BPS > 0 and spd < CRIT_THRESHOLD_BPS and (is_fup_confirmed is None or is_fup_confirmed()):
                    if crit_since is None:
                        crit_since = now
                    elif now - crit_since >= CRIT_SECONDS:
                        raise SlowTransferError(f"Kecepatan kritis {fmt_speed(spd)} selama >= {int(CRIT_SECONDS)}s")
                else:
                    crit_since = None

        ftp.storbinary(f"STOR {remote_tmp}", f, blocksize=16384, callback=callback)

    tui.set_worker(wid, rel, "verifikasi ukuran", local_size, local_size, 0.0)
    rsize = get_remote_size(ftp, remote_tmp)
    if rsize is None or rsize != local_size:
        safe_delete(ftp, remote_tmp)
        raise RuntimeError(f"Ukuran tidak cocok (lokal={local_size}B, remote={rsize}B) -> {remote_tmp} dihapus")

    tui.set_worker(wid, rel, "rename atomik", local_size, local_size, 0.0)
    ftp.rename(remote_tmp, remote_target)


def upload_onetime_restore_key(ftp):
    key = secrets.token_hex(32)
    key_hash = hashlib.sha256(key.encode("utf-8")).hexdigest()
    payload = json.dumps({
        "hash": key_hash,
        "exp": int(time.time()) + 1800,
    }).encode("utf-8")
    ftp.storbinary(f"STOR {DOCROOT_BASE}/.syn_restore_key_{key_hash[:12]}", io.BytesIO(payload))
    return key


def call_gz_restore(rels, otp_key=None):
    targets = ",".join(rels)
    params = {"targets": targets}
    key = otp_key or RESTORE_KEY
    if key:
        params["k"] = key
    url = f"{RESTORE_URL}?{urllib.parse.urlencode(params)}"
    req = urllib.request.Request(url, headers={"User-Agent": "syn.sh/2.0"})
    try:
        with urllib.request.urlopen(req, timeout=180) as resp:
            body = resp.read().decode("utf-8", errors="replace")
    except urllib.error.HTTPError as e:
        body = e.read().decode("utf-8", errors="replace") if e.fp else ""
        if e.code == 403 or "forbidden" in body.lower():
            return {}, "403 forbidden: maintenance_key belum diset/tidak cocok", url
        return {}, f"HTTP {e.code}", url
    except Exception as e:
        return {}, f"Endpoint restore tak terjangkau ({e})", url

    if not body.strip():
        return {}, "Respons kosong dari endpoint restore", url
    if "aes.js" in body.lower() or "<html" in body.lower():
        return {}, "Tertahan challenge aes.js InfinityFree (buka manual di browser)", url
    if body.strip().lower() == "forbidden":
        return {}, "403 forbidden: maintenance_key belum diset/tidak cocok", url

    results = {}
    for line in body.splitlines():
        line = line.strip()
        if not line:
            continue
        if line.startswith("OK "):
            rest = line[3:]
            rel_part = rest.split(" = ", 1)[0].strip()
            results[rel_part] = ("ok", line)
        else:
            parts = line.split(" ", 1)
            if len(parts) == 2:
                results[parts[1].strip()] = ("fail", line)
    return results, None, url


def call_gz_restore_bundle(bundle_name, otp_key=None):
    params = {"bundle": bundle_name}
    key = otp_key or RESTORE_KEY
    if key:
        params["k"] = key
    url = f"{RESTORE_URL}?{urllib.parse.urlencode(params)}"
    req = urllib.request.Request(url, headers={"User-Agent": "syn.sh/2.0"})
    try:
        with urllib.request.urlopen(req, timeout=180) as resp:
            body = resp.read().decode("utf-8", errors="replace")
    except urllib.error.HTTPError as e:
        body = e.read().decode("utf-8", errors="replace") if e.fp else ""
        if e.code == 403 or "forbidden" in body.lower():
            return {}, "403 forbidden: maintenance_key belum diset/tidak cocok", url
        return {}, f"HTTP {e.code}", url
    except Exception as e:
        return {}, f"Endpoint restore tak terjangkau ({e})", url

    if not body.strip():
        return {}, "Respons kosong dari endpoint restore", url
    if "aes.js" in body.lower() or "<html" in body.lower():
        return {}, "Tertahan challenge aes.js InfinityFree (buka manual di browser)", url
    if body.strip().lower() == "forbidden":
        return {}, "403 forbidden: maintenance_key belum diset/tidak cocok", url

    results = {}
    for line in body.splitlines():
        line = line.strip()
        if not line:
            continue
        if line.startswith("OK "):
            rel_part = line[3:].split(" = ", 1)[0].strip()
            results[rel_part] = ("ok", line)
        else:
            parts = line.split(" ", 1)
            if len(parts) == 2:
                results[parts[1].strip()] = ("fail", line)
    return results, None, url


def main():
    files = list_local_files()
    if not files:
        print(" ✓ Tidak ada file lokal untuk disinkronkan.")
        return 0

    hashes = {rel: sha1_file(os.path.join(SOURCE_DIR, rel)) for rel in files}
    if INIT_MANIFEST:
        save_manifest(files, hashes)
        print(f" ✓ Manifest diinisialisasi ({len(files)} file)")
        return 0

    manifest = load_manifest()
    changed = [rel for rel in files if manifest.get(rel) != hashes[rel]]
    in_changed = set(changed)
    missing = []

    if VERIFY_REMOTE:
        check_dirs = sorted({os.path.dirname(r) or "." for r in files})
        print(f"==> Verifikasi keberadaan file di FTP ({len(check_dirs)} direktori) ...")
        try:
            remote_set = fetch_remote_files(check_dirs)
            for rel in files:
                if rel not in remote_set and rel not in in_changed:
                    changed.append(rel)
                    missing.append(rel)
                    in_changed.add(rel)
            if missing:
                print(f" ⚠ {len(missing)} file ada di manifest tapi hilang di FTP (akan di-upload ulang)")
        except Exception as e:
            if STRICT_VERIFY:
                print(f" ✗ Verifikasi FTP gagal (--verify aktif): {e}", file=sys.stderr)
                return 1
            print(f" ⚠ Verifikasi FTP gagal ({e}); lanjut dengan manifest lokal saja")

    if not changed:
        print(" ✓ Semua file sinkron (manifest + FTP)")
        return 0

    if DRY_RUN:
        conn = f"Paralel ({JOBS} koneksi)" if JOBS > 1 else "Sekuensial (1 koneksi)"
        print(f" ⚠ dry-run [{PROJECT_NAME} -> {FTP_ROOT}] [{conn}]: {len(changed)} file akan di-upload ({len(missing)} hilang di FTP):")
        for rel in changed:
            print(f"    {rel}")
        return 0

    total_bytes = sum(os.path.getsize(os.path.join(SOURCE_DIR, r)) for r in changed)
    tui = TUI(len(changed), total_bytes, JOBS, "FTP PUSH (atomik .synup)")
    stop_requested = False

    def handle_sigint(signum, frame):
        nonlocal stop_requested
        stop_requested = True
        tui.log("warn", "Interupsi diterima, menghentikan worker...")

    signal.signal(signal.SIGINT, handle_sigint)

    q = queue.Queue()
    for rel in changed:
        q.put(rel)

    manifest_lock = threading.Lock()
    failed_for_gz = []
    failed_lock = threading.Lock()
    cb_lock = threading.Lock()
    consecutive_errors = 0
    slow_lock = threading.Lock()
    slow_mode = False
    local_net_slow = False
    last_net_probe_ts = 0.0
    probe_in_progress = False
    adaptive_queue = []
    probe_fast_threshold = max(SLOW_THRESHOLD_BPS * 2, 50 * 1024)

    def _run_web_probe(ftp_spd):
        nonlocal slow_mode, local_net_slow, last_net_probe_ts, probe_in_progress
        try:
            web_bps = probe_local_internet_speed()
            with slow_lock:
                last_net_probe_ts = time.monotonic()
                if web_bps >= probe_fast_threshold:
                    local_net_slow = False
                    slow_mode = True
                    tui.local_net_slow = False
                    tui.slow_mode = True
                    tui.log("warn", f"Uji web cepat ({fmt_speed(web_bps)}) sementara FTP lambat ({fmt_speed(ftp_spd)}) -> FUP FTP terkonfirmasi, aktifkan mode adaptif (sekuensial + kompresi/bundle)")
                else:
                    local_net_slow = True
                    tui.local_net_slow = True
                    tui.local_net_bps = web_bps
                    tui.log("warn", f"Koneksi komputer Anda sedang lambat (uji web: {fmt_speed(web_bps)}) — tetap lanjut upload normal (uji ulang dalam 10 detik)")
        finally:
            with slow_lock:
                probe_in_progress = False

    def activate_slow_mode(spd):
        nonlocal probe_in_progress
        with slow_lock:
            if slow_mode or probe_in_progress:
                return
            if local_net_slow and (time.monotonic() - last_net_probe_ts) < 10.0:
                return
            probe_in_progress = True
        threading.Thread(target=_run_web_probe, args=(spd,), daemon=True).start()

    def is_fup_confirmed():
        return slow_mode

    tui.start()
    try:
        def worker_fn(wid):
            nonlocal stop_requested, consecutive_errors
            ftp = None
            known_dirs = set()
            while not stop_requested:
                try:
                    with slow_lock:
                        if slow_mode:
                            if wid != 1:
                                break
                            # Kuras sisa antrean ke mode adaptif (kompresi/bundle)
                            try:
                                rem = q.get_nowait()
                                adaptive_queue.append(rem)
                                q.task_done()
                                continue
                            except queue.Empty:
                                break
                    try:
                        rel = q.get_nowait()
                    except queue.Empty:
                        break
                    local_path = os.path.join(SOURCE_DIR, rel)
                    if not os.path.isfile(local_path):
                        tui.log("warn", f"Lewati (file lokal hilang): {rel}")
                        tui.mark_done("fail", 0)
                        q.task_done()
                        continue

                    local_size = os.path.getsize(local_path)
                    rel_dir = os.path.dirname(rel)
                    remote_target = f"{FTP_ROOT}/{rel}"
                    remote_tmp = f"{remote_target}.synup"
                    uploaded = False

                    for attempt in range(1, RETRIES + 1):
                        if stop_requested:
                            break
                        try:
                            if ftp is None:
                                tui.set_worker(wid, rel, "koneksi FTP", 0, local_size, 0.0)
                                ftp = open_ftp(timeout=120)
                            if rel_dir and rel_dir != "." and rel_dir not in known_dirs:
                                ensure_remote_dirs(ftp, [rel_dir], known_dirs)

                            phase = "upload .synup" if attempt == 1 else f"retry {attempt}/{RETRIES}"
                            t_file = time.monotonic()
                            upload_stream_verified(
                                ftp, local_path, remote_tmp, remote_target, local_size,
                                tui, wid, rel, phase, monitor_speed=True, on_slow=activate_slow_mode,
                                is_fup_confirmed=is_fup_confirmed
                            )
                            spd = local_size / max(0.001, time.monotonic() - t_file)
                            tui.log("ok", f"{rel} ({fmt_bytes(local_size)}, {fmt_speed(spd)})")
                            with manifest_lock:
                                manifest[rel] = hashes[rel]
                                save_manifest(files, manifest)
                            with cb_lock:
                                consecutive_errors = 0
                            tui.mark_done("ok", local_size)
                            uploaded = True
                            break
                        except SlowTransferError as e:
                            tui.log("warn", f"[W{wid}] {rel} dihentikan (Slow-Speed Guard): {e}")
                            activate_slow_mode(0.0)
                            try:
                                if ftp is not None:
                                    ftp.close()
                            except Exception:
                                pass
                            ftp = None
                            try:
                                cleanup_ftp = open_ftp(timeout=30)
                                safe_delete(cleanup_ftp, remote_tmp)
                                cleanup_ftp.quit()
                            except Exception:
                                pass
                            with failed_lock:
                                adaptive_queue.append(rel)
                            uploaded = True
                            break
                        except Exception as e:
                            tui.log("warn", f"[W{wid}] {rel} percobaan {attempt}/{RETRIES} gagal: {e}")
                            try:
                                if ftp is not None:
                                    ftp.close()
                            except Exception:
                                pass
                            ftp = None
                            if attempt < RETRIES:
                                time.sleep(min(5, attempt * 1.5))

                    if not uploaded and not stop_requested:
                        with cb_lock:
                            consecutive_errors += 1
                            if consecutive_errors >= 3:
                                stop_requested = True
                                tui.log("err", "Circuit breaker aktif (3 kegagalan berturut-turut) — upload dihentikan untuk menghemat FUP")
                        if not stop_requested:
                            with failed_lock:
                                failed_for_gz.append(rel)
                            tui.log("warn", f"{rel} masuk antrean fallback gz+restore")

                    if slow_mode and not stop_requested:
                        time.sleep(2.0)
                    tui.set_worker(wid, "-", "idle", 0, 0, 0.0)
                    q.task_done()
                except Exception as exc:
                    tui.log("err", f"[W{wid}] Fatal worker error: {exc}")
                    break

            if ftp is not None:
                try:
                    ftp.quit()
                except Exception:
                    pass

        threads = [threading.Thread(target=worker_fn, args=(i,), daemon=True) for i in range(1, JOBS + 1)]
        for t in threads:
            t.start()
        for t in threads:
            t.join()

        manual_url = None
        manual_reason = None

        # Mode Adaptif: Bundling 1 arsip jika sisa >= BUNDLE_MIN, atau alihkan ke gz per file
        if adaptive_queue and not stop_requested:
            if len(adaptive_queue) >= BUNDLE_MIN:
                bundle_name = f".syn_bundle_{int(time.time())}.json.gz"
                bundle_local = os.path.join(SOURCE_DIR, bundle_name)
                try:
                    payload_files = []
                    raw_total = 0
                    bundle_rel_map = {}
                    for rel in adaptive_queue:
                        lp = os.path.join(SOURCE_DIR, rel)
                        with open(lp, "rb") as fsrc:
                            raw_bytes = fsrc.read()
                        raw_total += len(raw_bytes)
                        drel = docroot_rel(rel)
                        bundle_rel_map[drel] = rel
                        payload_files.append({
                            "path": drel,
                            "sha1": hashes[rel],
                            "b64": base64.b64encode(raw_bytes).decode("ascii"),
                        })
                    with gzip.open(bundle_local, "wb", compresslevel=9) as gzf:
                        gzf.write(json.dumps({"files": payload_files}).encode("utf-8"))
                    bsz = os.path.getsize(bundle_local)
                    saved_pct = max(0.0, (1.0 - bsz / max(1, raw_total)) * 100.0)
                    tui.log("info", f"Bundle {len(adaptive_queue)} file: {fmt_bytes(raw_total)} -> {fmt_bytes(bsz)} (hemat {saved_pct:.0f}%)")
                    ftp = open_ftp(timeout=120)
                    remote_b = f"{DOCROOT_BASE}/{bundle_name}"
                    upload_stream_verified(ftp, bundle_local, f"{remote_b}.synup", remote_b, bsz, tui, 1, bundle_name, "upload bundle", monitor_speed=False)
                    otp_key = upload_onetime_restore_key(ftp)
                    try:
                        ftp.quit()
                    except Exception:
                        pass
                    tui.set_worker(1, bundle_name, "ekstrak bundle", bsz, bsz, 0.0)
                    res_map, err_msg, manual_url = call_gz_restore_bundle(bundle_name, otp_key=otp_key)
                    if err_msg:
                        manual_reason = err_msg
                        tui.log("warn", f"bundle restore: {err_msg}")
                        for rel in adaptive_queue:
                            tui.mark_done("fail", os.path.getsize(os.path.join(SOURCE_DIR, rel)))
                    else:
                        for rel in adaptive_queue:
                            lsz = os.path.getsize(os.path.join(SOURCE_DIR, rel))
                            drel = docroot_rel(rel)
                            st, detail = res_map.get(drel, ("fail", f"Tidak ada respons untuk {drel}"))
                            if st == "ok":
                                tui.log("ok", f"Bundle OK: {rel}")
                                with manifest_lock:
                                    manifest[rel] = hashes[rel]
                                    save_manifest(files, manifest)
                                tui.mark_done("fallback", lsz)
                            else:
                                tui.log("err", f"Bundle gagal: {detail}")
                                tui.mark_done("fail", lsz)
                except Exception as e:
                    tui.log("err", f"Upload/ekstrak bundle gagal: {e}")
                    for rel in adaptive_queue:
                        tui.mark_done("fail", os.path.getsize(os.path.join(SOURCE_DIR, rel)))
                finally:
                    if os.path.exists(bundle_local):
                        os.remove(bundle_local)
            else:
                tui.log("info", f"Mode adaptif: {len(adaptive_queue)} file dialihkan ke kompresi .gz per file")
                failed_for_gz.extend(adaptive_queue)

        if failed_for_gz and not stop_requested:
            tui.log("info", f"Memulai fallback gz+restore aman untuk {len(failed_for_gz)} file...")
            gz_uploaded = []
            try:
                ftp = open_ftp(timeout=120)
                known_dirs = set()
                for rel in failed_for_gz:
                    local_path = os.path.join(SOURCE_DIR, rel)
                    local_size = os.path.getsize(local_path)
                    rel_dir = os.path.dirname(rel)
                    if rel_dir and rel_dir != ".":
                        ensure_remote_dirs(ftp, [rel_dir], known_dirs)
                    gz_local = local_path + ".syn_tmp.gz"
                    try:
                        with open(local_path, "rb") as src, gzip.open(gz_local, "wb", compresslevel=9) as dst:
                            shutil.copyfileobj(src, dst)
                        gz_size = os.path.getsize(gz_local)
                        remote_gz = f"{FTP_ROOT}/{rel}.gz"
                        remote_gz_tmp = f"{remote_gz}.synup"
                        upload_stream_verified(ftp, gz_local, remote_gz_tmp, remote_gz, gz_size, tui, 1, rel, "fallback gz")
                        gz_uploaded.append(rel)
                        tui.log("ok", f"Upload .gz terverifikasi: {rel}.gz ({fmt_bytes(gz_size)})")
                    except Exception as e:
                        tui.log("err", f"Fallback upload .gz gagal untuk {rel}: {e}")
                        tui.mark_done("fail", local_size)
                    finally:
                        if os.path.exists(gz_local):
                            os.remove(gz_local)
                otp_key = upload_onetime_restore_key(ftp) if gz_uploaded else None
                try:
                    ftp.quit()
                except Exception:
                    pass
            except Exception as e:
                otp_key = None
                tui.log("err", f"Koneksi FTP fallback gagal: {e}")

            if gz_uploaded:
                tui.set_worker(1, f"{len(gz_uploaded)} file", "gz_restore HTTP", 0, 0, 0.0)
                res_map, err_msg, manual_url = call_gz_restore([docroot_rel(r) for r in gz_uploaded], otp_key=otp_key)
                if err_msg:
                    manual_reason = err_msg
                    tui.log("warn", f"gz_restore: {err_msg}")
                    for rel in gz_uploaded:
                        tui.mark_done("fail", os.path.getsize(os.path.join(SOURCE_DIR, rel)))
                else:
                    for rel in gz_uploaded:
                        lsz = os.path.getsize(os.path.join(SOURCE_DIR, rel))
                        drel = docroot_rel(rel)
                        st, detail = res_map.get(drel, ("fail", f"Tidak ada respons untuk {drel}"))
                        if st == "ok":
                            tui.log("ok", f"Restore OK: {rel}")
                            with manifest_lock:
                                manifest[rel] = hashes[rel]
                                save_manifest(files, manifest)
                            tui.mark_done("fallback", lsz)
                        else:
                            tui.log("err", f"Restore gagal: {detail}")
                            tui.mark_done("fail", lsz)
    finally:
        tui.stop()

    unprocessed = max(0, len(changed) - tui.done_files)
    if unprocessed > 0:
        tui.fail_files += unprocessed

    elapsed = time.monotonic() - tui.start_time
    avg_spd = tui.bytes_committed / max(0.001, elapsed)
    print(f"==> Ringkasan Deploy [{tui.conn_label()}]:")
    print(f"    Sukses (.synup) : {tui.ok_files}")
    print(f"    Fallback (gz)   : {tui.fallback_files}")
    print(f"    Gagal/Batal     : {tui.fail_files}")
    print(f"    Total Data      : {fmt_bytes(tui.bytes_committed)} dalam {elapsed:.1f}s ({fmt_speed(avg_spd)})")

    err_logs = [(ts, lvl, msg) for ts, lvl, msg in tui.logs if lvl in ("err", "warn")]
    if err_logs and (tui.fail_files > 0 or stop_requested):
        print("==> Log Error/Peringatan Terakhir:")
        for ts, lvl, msg in err_logs[-10:]:
            prefix = "✗" if lvl == "err" else "⚠"
            print(f"    [{ts}] {prefix} {msg}")

    if manual_url and manual_reason:
        is_tty = sys.stdout.isatty()
        y_bold = "\033[1;33m" if is_tty else ""
        c_bold = "\033[1;36m" if is_tty else ""
        reset = "\033[0m" if is_tty else ""
        bar = "═" * 72
        sep = "─" * 72
        print("")
        print(f"{y_bold}╔{bar}╗{reset}")
        print(f"{y_bold}║ {'⚠  GZ_RESTORE MANUAL — BUKA DI BROWSER':<70} ║{reset}")
        print(f"{y_bold}╠{sep}╣{reset}")
        print(f"  {'Proyek':<14}: {PROJECT_NAME}")
        print(f"  {'Alasan':<14}: {manual_reason}")
        print(f"  {'Masa Berlaku':<14}: 30 menit (OTP sekali pakai)")
        print(f"{y_bold}╟{sep}╢{reset}")
        print(f"  {c_bold}Link Restore:{reset}")
        print(f"  {manual_url}")
        print(f"{y_bold}╚{bar}╝{reset}")
        print("")
    return 1 if tui.fail_files > 0 or stop_requested or (tui.ok_files + tui.fallback_files) < len(changed) else 0


if __name__ == "__main__":
    sys.exit(main())
PYEOF
}

do_ftp_fetch() {
  log "FTP fetch (kode/app) FTP -> lokal (tanpa data runtime/.uploads)"
  check_ftp_reachable
  local script; script="$(mktemp)"
  {
    lftp_header
    echo "set net:timeout 300"; echo "set xfer:timeout 300"; echo "set ftp:passive-mode on"
    echo "set net:max-retries 5"; echo "set xfer:clobber yes"; echo "open $FTP_HOST"
    echo "mirror --no-perms --only-newer --exclude-glob data.json --exclude-glob default.json --exclude-glob insights.json --exclude-glob authors.json --exclude-glob assessments.json --exclude-glob s3_config.php --exclude-glob storage_config.php --exclude-glob storage_index.json --exclude-glob storage_mirror_queue.json --exclude-glob .storage_mirror_last_sync --exclude-glob .s3_usage.json --exclude-glob .s3_uploads.json --exclude-glob \".uploads/\" --exclude-glob \".git/\" --exclude-glob \".github/\" --exclude-glob \".backups/\" --exclude-glob \".store/\" --exclude-glob \".local-s3/\" --exclude-glob \".local/\" --exclude-glob \"seo-cache/\" --exclude-glob \".kilo/\" --exclude-glob \"scripts/\" --exclude-glob \"terpadu/\" --exclude-glob \"docs/\" --exclude-glob \".crush/\" --exclude-glob \".freebuff/\" \"$FTP_ROOT\" \"$REPO_DIR\""
    echo "bye"
  } > "$script"
  if [ "$DRY_RUN" = 1 ]; then warn "[dry-run] skrip lftp (fetch):"; sed 's/^/    /' "$script"; rm -f "$script"; return; fi
  if timeout 300 lftp -f "$script"; then rm -f "$script"; ok "Fetch selesai"; else rm -f "$script"; die "Fetch gagal"; fi
}

do_sub_deploys() {
  local deploy_scripts=()
  if [ -f "$REPO_DIR/terpadu/terpadu-syn.sh" ]; then
    deploy_scripts+=("$REPO_DIR/terpadu/terpadu-syn.sh")
  fi
  if [ -d "$REPO_DIR/terpadu" ]; then
    while IFS= read -r s; do
      [ -n "$s" ] && deploy_scripts+=("$s")
    done < <(find "$REPO_DIR/terpadu" -type f -name "deploy.sh" | sort)
  fi

  if [ "${#deploy_scripts[@]}" -eq 0 ]; then
    return 0
  fi

  local sub_args=()
  [ "$DRY_RUN" = 1 ] && sub_args+=(--dry-run)
  [ "$VERIFY_REMOTE" = 0 ] && sub_args+=(--no-verify)
  [ "$NO_TUI" = 1 ] && sub_args+=(--no-tui)

  log "Menjalankan semua script deploy subproyek (${#deploy_scripts[@]})"
  local failed_scripts=()
  for s in "${deploy_scripts[@]}"; do
    local rel="${s#"$REPO_DIR/"}"
    log "Deploy subproyek: $rel"
    if ( unset SYN_MANIFEST SYN_FTP_ROOT SYN_SOURCE_DIR SYN_PROJECT_NAME SYN_ONLY_FILES SYN_EXCLUDE_GLOBS; bash "$s" "${sub_args[@]}" ); then
      ok "$rel selesai"
    else
      warn "$rel gagal"
      failed_scripts+=("$rel")
    fi
  done

  if [ "${#failed_scripts[@]}" -gt 0 ]; then
    warn "Sebagian script deploy subproyek gagal: ${failed_scripts[*]}"
    return 1
  fi
}

case "$MODE" in
  push)
    [ "$DO_FTP" = 1 ] && do_ftp_push
    [ "$DO_FTP" = 1 ] && [ "$DO_SUB_DEPLOY" = 1 ] && do_sub_deploys
    [ "$DO_GIT" = 1 ] && do_git
    ;;
  fetch) do_ftp_fetch ;;
esac

log "Selesai."
