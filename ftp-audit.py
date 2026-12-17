#!/usr/bin/env python3
"""Audit duplikat, unused/orphan file, dan pembersihan file sisa di server FTP (ukmipolmed.xo.je)."""

import argparse
import collections
import ftplib
import netrc
import os
import re
import ssl
import sys
import time

FTP_HOST = "ftpupload.net"
FTP_ROOT = "/ukmipolmed.xo.je/htdocs"

# Pola file sisa upload/sampah yang aman dibersihkan dengan --clean
CLEANABLE_PAT = re.compile(
    r"(\.synup|\.gz|\.bak|\.old|\.orig|\.tmp|\.swp|~$|\s\(\d+\)|\.syn_restore_key)",
    re.I,
)
# Pola laporan audit yang lebih luas (termasuk kata kunci untuk ditinjau manual)
SUSP_PAT = re.compile(
    r"(\.synup|\.gz|\.bak|\.old|\.orig|\.tmp|\.swp|\.zip|\.tar|copy|backup|_old|-old|~|\s\(\d+\)|\.syn_restore)",
    re.I,
)


def get_creds():
    for p in (".netrc", os.path.expanduser("~/.netrc")):
        if os.path.isfile(p):
            nc = netrc.netrc(p)
            auth = nc.authenticators(FTP_HOST)
            if auth:
                return auth[0], auth[2]
    raise RuntimeError(f"Kredensial FTP untuk {FTP_HOST} tidak ditemukan di .netrc")


def connect(user, passwd, ctx, timeout=12):
    ftp = ftplib.FTP_TLS(context=ctx, timeout=timeout)
    ftp.connect(FTP_HOST, 21, timeout=timeout)
    ftp.auth()
    ftp.login(user, passwd)
    ftp.prot_c()
    ftp.set_pasv(True)
    return ftp


def ftp_to_local(rel_path):
    if rel_path.startswith("terpadu/mai/mentoring/"):
        return "terpadu/mentoring-agama-islam/kelola-kelompok-mentoring/" + rel_path[len("terpadu/mai/mentoring/"):]
    return rel_path


def scan_ftp(subpath="", verbose=False):
    user, passwd = get_creds()
    ctx = ssl.create_default_context()
    ftp = connect(user, passwd, ctx)

    start_path = FTP_ROOT if not subpath else f"{FTP_ROOT}/{subpath.strip('/')}"
    files, dirs, errors = [], [], []
    queue = [start_path]
    visited = set()

    while queue:
        path = queue.pop(0)
        if path in visited:
            continue
        visited.add(path)
        rel_dir = path[len(FTP_ROOT):].lstrip("/") or "."

        lines, ok = [], False
        for attempt in range(3):
            try:
                lines = []
                ftp.dir("-a", path, lines.append)
                ok = True
                break
            except Exception as e:
                if verbose:
                    print(f"  [retry {attempt + 1}] {rel_dir}: {e}", flush=True)
                try:
                    ftp.close()
                except Exception:
                    pass
                time.sleep(0.5)
                try:
                    ftp = connect(user, passwd, ctx)
                except Exception as e2:
                    if attempt == 2:
                        errors.append((rel_dir, str(e2)))
                        break
                    continue
                if attempt == 2:
                    errors.append((rel_dir, str(e)))
        if not ok:
            continue

        cnt = 0
        for line in lines:
            parts = line.split(None, 8)
            if len(parts) < 9:
                continue
            perms, _, _, _, size, m1, m2, m3, name = parts
            if name in (".", ".."):
                continue
            full = f"{path}/{name}"
            rel = full[len(FTP_ROOT) + 1:]
            if perms.startswith("d"):
                dirs.append(rel)
                queue.append(full)
            else:
                files.append({"path": rel, "size": int(size), "date": f"{m1} {m2} {m3}"})
                cnt += 1
        if verbose:
            print(f"  scanned {rel_dir} ({cnt} files, queue={len(queue)})", flush=True)

    try:
        ftp.quit()
    except Exception:
        pass
    return files, dirs, errors


def delete_ftp_files(paths, dry_run=False):
    if not paths:
        print("Tidak ada file yang perlu dihapus.")
        return 0

    if dry_run:
        print(f"[DRY-RUN] Akan menghapus {len(paths)} file:")
        for rel in paths:
            print(f"  - {rel}")
        return 0

    user, passwd = get_creds()
    ctx = ssl.create_default_context()
    ftp = connect(user, passwd, ctx, timeout=20)
    failed = 0

    try:
        for rel in paths:
            rel_clean = rel.lstrip("/")
            remote = f"{FTP_ROOT}/{rel_clean}"
            try:
                resp = ftp.delete(remote)
                print(f"OK deleted: {rel_clean} ({resp})", flush=True)
            except Exception as e:
                print(f"ERR {rel_clean}: {e}", flush=True)
                failed += 1
    finally:
        try:
            ftp.quit()
        except Exception:
            pass
    return 1 if failed else 0


def confirm_delete(paths):
    print(f"\nFile yang akan dihapus ({len(paths)}):")
    for rel in paths:
        print(f"  - {rel}")
    if not sys.stdin.isatty():
        print("Dibatalkan: jalankan dengan --yes untuk konfirmasi otomatis atau --dry-run untuk pratinjau.", file=sys.stderr)
        return False
    ans = input("\nLanjutkan hapus semua file di atas dari FTP? [y/N]: ").strip().lower()
    return ans in ("y", "yes")


def print_audit_report(ftp_files, ftp_dirs, errors):
    print("=== RINGKASAN FTP ===")
    print(f"Total file: {len(ftp_files)} | Total dir: {len(ftp_dirs)} | Errors: {len(errors)}")
    for d, err in errors:
        print(f"  ERR: {d} -> {err}")

    not_in_local = [x for x in ftp_files if not os.path.exists(ftp_to_local(x["path"]))]
    print(f"\n=== FILE DI FTP YANG TIDAK ADA DI LOKAL ({len(not_in_local)}) ===")
    for x in sorted(not_in_local, key=lambda i: i["path"]):
        print(f"  {x['size']:>10}  {x['date']:<12}  {x['path']}")

    susp = [x for x in ftp_files if SUSP_PAT.search(x["path"])]
    print(f"\n=== FILE MENCURIGAKAN (BACKUP/TMP/SYNUP/GZ) ({len(susp)}) ===")
    for x in sorted(susp, key=lambda i: i["path"]):
        print(f"  {x['size']:>10}  {x['date']:<12}  {x['path']}")

    by_base = collections.defaultdict(list)
    for x in ftp_files:
        by_base[os.path.basename(x["path"])].append(x)
    print("\n=== NAMA FILE DUPLIKAT (BASENAME SAMA) ===")
    for base, items in sorted(by_base.items()):
        if len(items) > 1:
            print(f"  [{base}] ({len(items)}x):")
            for it in sorted(items, key=lambda i: i["path"]):
                print(f"    {it['size']:>10}  {it['date']:<12}  {it['path']}")

    by_size = collections.defaultdict(list)
    for x in ftp_files:
        if x["size"] >= 500:
            by_size[x["size"]].append(x)
    print("\n=== UKURAN IDENTIK (>= 500B) ===")
    for sz, items in sorted(by_size.items(), reverse=True):
        if len(items) > 1:
            print(f"  [{sz} bytes] ({len(items)}x):")
            for it in sorted(items, key=lambda i: i["path"]):
                print(f"    {it['date']:<12}  {it['path']}")


def parse_args():
    p = argparse.ArgumentParser(description="Audit & pembersihan file sisa/duplikat di server FTP (ukmipolmed.xo.je).")
    p.add_argument("--path", default="", help="Subdirektori FTP yang dipindai (mis. 'terpadu')")
    p.add_argument("--clean", action="store_true", help="Hapus file sisa upload/sampah (.synup, .gz, .bak, .tmp, .old, dll.)")
    p.add_argument("--delete", nargs="+", metavar="REL_PATH", help="Hapus path relatif tertentu di FTP tanpa scan penuh")
    p.add_argument("--dry-run", action="store_true", help="Pratinjau file yang akan dihapus tanpa menghapus")
    p.add_argument("-y", "--yes", action="store_true", help="Lewati konfirmasi interaktif saat menghapus")
    p.add_argument("-v", "--verbose", action="store_true", help="Tampilkan progres tiap direktori yang dipindai")
    return p.parse_args()


def main():
    args = parse_args()

    if args.delete:
        if not args.dry_run and not args.yes and not confirm_delete(args.delete):
            return 1
        return delete_ftp_files(args.delete, dry_run=args.dry_run)

    ftp_files, ftp_dirs, errors = scan_ftp(subpath=args.path, verbose=args.verbose)
    print_audit_report(ftp_files, ftp_dirs, errors)

    if args.clean:
        targets = sorted(x["path"] for x in ftp_files if CLEANABLE_PAT.search(x["path"]))
        if not targets:
            print("\nTidak ditemukan file sisa (.synup/.gz/.bak/.tmp/dll.) untuk dibersihkan.")
            return 0
        if not args.dry_run and not args.yes and not confirm_delete(targets):
            return 1
        return delete_ftp_files(targets, dry_run=args.dry_run)

    return 0


if __name__ == "__main__":
    sys.exit(main())
