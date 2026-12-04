#!/usr/bin/env python3
"""Build or validate a clean distributable release candidate zip for WPICP."""

from __future__ import annotations

import argparse
import fnmatch
import os
from pathlib import Path
import sys
import zipfile

PLUGIN_SLUG = "wpicp"
DEFAULT_OUTPUT = "/tmp/wpicp-candidate.zip"
FIXED_ZIP_TIME = (2026, 1, 1, 0, 0, 0)

REQUIRED_FILES = ("wpicp.php", "readme.txt", "uninstall.php")
REQUIRED_DIRS = ("src/", "assets/", "templates/", "lib/")
FORBIDDEN_PREFIXES = ("prototypes/", "tests/", "scripts/", ".git/")


def load_distignore(repo_root: Path) -> list[str]:
    """Parse non-empty, non-comment patterns from .distignore."""
    distignore = repo_root / ".distignore"
    if not distignore.is_file():
        raise FileNotFoundError(f"Missing required .distignore at {distignore}")
    rules: list[str] = []
    for raw in distignore.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#"):
            continue
        rules.append(line)
    return rules


def is_ignored(rel_posix: str, rules: list[str]) -> bool:
    """Return True if a repo-relative POSIX path matches any .distignore rule."""
    parts = rel_posix.split("/")
    top = parts[0]
    name = parts[-1]
    for rule in rules:
        if rule.endswith("/"):
            prefix = rule.rstrip("/")
            if rel_posix == prefix or rel_posix.startswith(prefix + "/") or prefix in parts[:-1]:
                return True
        elif "/" in rule:
            if fnmatch.fnmatch(rel_posix, rule):
                return True
        else:
            if fnmatch.fnmatch(rel_posix, rule) or fnmatch.fnmatch(name, rule) or fnmatch.fnmatch(top, rule):
                return True
    return False


def collect_files(repo_root: Path, rules: list[str]) -> list[tuple[str, Path]]:
    """Walk repo_root deterministically and return sorted (rel_posix, abs_path) pairs."""
    collected: list[tuple[str, Path]] = []
    for dirpath, dirnames, filenames in os.walk(repo_root):
        rel_dir = Path(dirpath).relative_to(repo_root)
        kept_dirs: list[str] = []
        for d in sorted(dirnames):
            rel_d = (rel_dir / d).as_posix() if rel_dir != Path(".") else d
            if not is_ignored(rel_d, rules) and not is_ignored(rel_d + "/", rules):
                kept_dirs.append(d)
        dirnames[:] = kept_dirs

        for fn in sorted(filenames):
            rel_f = (rel_dir / fn).as_posix() if rel_dir != Path(".") else fn
            if is_ignored(rel_f, rules):
                continue
            collected.append((rel_f, Path(dirpath) / fn))

    collected.sort(key=lambda item: item[0])
    return collected


def validate_file_list(rel_paths: list[str]) -> list[str]:
    """Verify required runtime paths are present and forbidden dev paths are absent."""
    errors: list[str] = []
    rel_set = set(rel_paths)

    for req in REQUIRED_FILES:
        if req not in rel_set:
            errors.append(f"Missing required runtime file: {req}")

    for req_dir in REQUIRED_DIRS:
        if not any(p.startswith(req_dir) for p in rel_paths):
            errors.append(f"Missing required runtime directory content: {req_dir}")

    for p in rel_paths:
        if p == ".git" or any(p.startswith(bad) for bad in FORBIDDEN_PREFIXES):
            errors.append(f"Forbidden dev path included: {p}")

    return errors


def build_zip(files: list[tuple[str, Path]], output_path: Path) -> None:
    """Write a deterministic zip archive prefixed with wpicp/ and verify its contents."""
    output_path.parent.mkdir(parents=True, exist_ok=True)
    with zipfile.ZipFile(output_path, "w", compression=zipfile.ZIP_DEFLATED) as zf:
        for rel_posix, abs_path in files:
            arcname = f"{PLUGIN_SLUG}/{rel_posix}"
            info = zipfile.ZipInfo(arcname, date_time=FIXED_ZIP_TIME)
            info.compress_type = zipfile.ZIP_DEFLATED
            mode = abs_path.stat().st_mode & 0o777
            info.external_attr = (0o100000 | mode) << 16
            zf.writestr(info, abs_path.read_bytes())

    with zipfile.ZipFile(output_path, "r") as zf:
        bad_entries: list[str] = []
        for name in zf.namelist():
            if not name.startswith(f"{PLUGIN_SLUG}/"):
                bad_entries.append(f"unexpected root: {name}")
                continue
            inner = name[len(PLUGIN_SLUG) + 1 :]
            if inner == ".git" or any(inner.startswith(bad) for bad in FORBIDDEN_PREFIXES):
                bad_entries.append(name)
        if bad_entries:
            raise RuntimeError(f"Archive verification failed; forbidden entries found: {bad_entries[:5]}")


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Validate or package WPICP release candidate.")
    parser.add_argument("--check", action="store_true", help="Validate distributable file list without writing a zip.")
    parser.add_argument("--output", default=DEFAULT_OUTPUT, help=f"Destination zip path (default: {DEFAULT_OUTPUT}).")
    args = parser.parse_args(argv)

    repo_root = Path(__file__).resolve().parent.parent
    rules = load_distignore(repo_root)
    files = collect_files(repo_root, rules)
    rel_paths = [rel for rel, _ in files]
    total_bytes = sum(path.stat().st_size for _, path in files)

    errors = validate_file_list(rel_paths)
    if errors:
        for err in errors:
            print(f"ERROR: {err}", file=sys.stderr)
        return 1

    if args.check:
        print(f"OK: {len(files)} distributable files, {total_bytes} bytes (prefix {PLUGIN_SLUG}/)")
        return 0

    out_path = Path(args.output)
    build_zip(files, out_path)
    zip_size = out_path.stat().st_size
    print(f"OK: wrote {out_path} ({len(files)} files, {total_bytes} raw bytes, {zip_size} zip bytes)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
