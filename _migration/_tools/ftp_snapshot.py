#!/usr/bin/env python3
"""Read-only recursive FTP snapshot of public_html via MLSD.

Writes TSV: TYPE<TAB>REL_PATH<TAB>SIZE<TAB>MODIFY
Exit 0 on success. Never uploads, deletes or modifies anything.
"""
from __future__ import annotations

import argparse
import ftplib
import os
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
ENV = ROOT / "sweb-migration" / "deploy.env"


def read_env(path: Path) -> dict[str, str]:
    out: dict[str, str] = {}
    for raw in path.read_text(encoding="utf-8-sig").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        out[key.strip()] = value.strip()
    return out


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--out", default=str(ROOT / "_migration" / "cutover-fs.tsv"))
    ap.add_argument("--max-depth", type=int, default=8)
    args = ap.parse_args()

    cfg = read_env(ENV)
    if cfg.get("MODE", "").lower() != "ftp":
        print(f"ERROR: MODE must be ftp, got {cfg.get('MODE')!r}", file=sys.stderr)
        return 2
    host = cfg["HOST"]
    user = cfg["USER"]
    password = cfg["PASS"]
    remote = cfg.get("REMOTE_PATH", "/").rstrip("/") or "/"

    ftp = ftplib.FTP(timeout=30)
    ftp.connect(host, int(cfg.get("PORT", "21")), timeout=30)
    ftp.login(user, password)
    ftp.set_pasv(True)

    rows: list[str] = []
    errors: list[str] = []
    dirs = 0

    def walk(rel: str, depth: int) -> None:
        nonlocal dirs
        if depth > args.max_depth:
            errors.append(f"DEPTH {rel}")
            return
        path = f"{remote}/{rel}" if rel else remote
        try:
            entries = list(ftp.mlsd(path, facts=["type", "size", "modify"]))
        except Exception as exc:  # noqa: BLE001 - report and continue
            errors.append(f"LIST {rel or '/'} :: {exc}")
            return
        dirs += 1
        if dirs % 20 == 0:
            print(f"dirs={dirs} rows={len(rows)} at {rel or '/'}", flush=True)
        for name, facts in entries:
            if name in (".", ".."):
                continue
            kind = facts.get("type", "file")
            if kind not in ("dir", "file"):
                continue
            child = f"{rel}/{name}" if rel else name
            rows.append(f"{kind}\t{child}\t{facts.get('size', '')}\t{facts.get('modify', '')}")
            if kind == "dir":
                walk(child, depth + 1)

    try:
        walk("", 0)
    finally:
        try:
            ftp.quit()
        except Exception:
            ftp.close()

    out = Path(args.out)
    out.parent.mkdir(parents=True, exist_ok=True)
    out.write_text("\n".join(rows) + ("\n" if rows else ""), encoding="utf-8", newline="\n")
    err = out.with_suffix(".errors.txt")
    err.write_text("\n".join(errors) + ("\n" if errors else ""), encoding="utf-8", newline="\n")
    print(f"OK rows={len(rows)} dirs={dirs} errors={len(errors)}")
    print(f"TSV {out}")
    print(f"ERR {err}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
