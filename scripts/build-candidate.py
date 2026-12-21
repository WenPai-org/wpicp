#!/usr/bin/env python3
"""Build or validate a clean distributable release candidate zip for WPICP."""

from __future__ import annotations

import argparse
import fnmatch
import hashlib
import os
from pathlib import Path
import re
import subprocess
import sys
import time
import zipfile

PLUGIN_SLUG = "wpicp"
MAIN_FILE = "wpicp.php"
EXPECTED_UPDATE_URI = "https://updates.wenpai.net"
DEFAULT_OUTPUT = "/tmp/wpicp-candidate.zip"
FIXED_ZIP_TIME = (2026, 1, 1, 0, 0, 0)

RUNTIME_FILES = ("wpicp.php", "readme.txt", "uninstall.php", "LICENSE")
RUNTIME_ROOTS = ("assets/", "languages/", "lib/wenpai-admin-ui/", "src/", "templates/")
REQUIRED_DIRS = ("src/", "assets/", "templates/", "lib/wenpai-admin-ui/")
KIT_SKIP = (
    "lib/wenpai-admin-ui/scripts/",
    "lib/wenpai-admin-ui/phpcs.xml.dist",
)
FORBIDDEN_PREFIXES = (
    "lib/plugin-update-checker/",
    "lib/updatepulse-updater/",
    "prototypes/",
    "tests/",
    "scripts/",
    "docs/",
    "dist/",
    "vendor/",
    "node_modules/",
    ".git/",
    ".github/",
    ".forgejo/",
)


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


def is_runtime_allowed(rel_posix: str, rules: list[str]) -> bool:
    """Enforce explicit runtime allowlist AND .distignore / dotfile / kit dev exclusions."""
    if any(part.startswith(".") for part in rel_posix.split("/")):
        return False
    if rel_posix in KIT_SKIP or any(rel_posix.startswith(skip) for skip in KIT_SKIP):
        return False
    if any(rel_posix.startswith(bad) for bad in FORBIDDEN_PREFIXES):
        return False
    if is_ignored(rel_posix, rules):
        return False
    return rel_posix in RUNTIME_FILES or any(rel_posix.startswith(root) for root in RUNTIME_ROOTS)


def iter_candidate_paths(repo_root: Path) -> list[str]:
    """Prefer tracked git paths so untracked local scratch files never leak into ZIPs."""
    try:
        raw = subprocess.check_output(
            ["git", "-C", str(repo_root), "ls-files", "-z"],
            stderr=subprocess.DEVNULL,
        )
        return sorted(item.decode("utf-8") for item in raw.split(b"\0") if item)
    except Exception:
        rels: list[str] = []
        for dirpath, dirnames, filenames in os.walk(repo_root):
            dirnames[:] = sorted(d for d in dirnames if d != ".git")
            rel_dir = Path(dirpath).relative_to(repo_root)
            for fn in sorted(filenames):
                rel_f = (rel_dir / fn).as_posix() if rel_dir != Path(".") else fn
                rels.append(rel_f)
        return sorted(rels)


def collect_files(repo_root: Path, rules: list[str]) -> list[tuple[str, Path]]:
    """Collect sorted (rel_posix, abs_path) pairs matching the runtime allowlist."""
    collected: list[tuple[str, Path]] = []
    for rel_f in iter_candidate_paths(repo_root):
        if not is_runtime_allowed(rel_f, rules):
            continue
        abs_path = repo_root / rel_f
        if abs_path.is_file():
            collected.append((rel_f, abs_path))
    collected.sort(key=lambda item: item[0].encode("utf-8"))
    return collected


def validate_metadata(repo_root: Path, expected_version: str | None = None) -> tuple[str, list[str]]:
    """Verify plugin header Version, WPICP_VERSION, Update URI, and readme.txt parity."""
    errors: list[str] = []
    plugin_path = repo_root / MAIN_FILE
    readme_path = repo_root / "readme.txt"
    if not plugin_path.is_file() or not readme_path.is_file():
        return expected_version or "0.0.0", [f"Missing {MAIN_FILE} or readme.txt"]

    plugin = plugin_path.read_text(encoding="utf-8")
    readme = readme_path.read_text(encoding="utf-8")

    header_m = re.search(r"^\s*\*\s*Version:\s*(\S+)\s*$", plugin, re.MULTILINE)
    const_m = re.search(r"define\(\s*'WPICP_VERSION'\s*,\s*'([^']+)'\s*\)", plugin)
    stable_m = re.search(r"^Stable tag:\s*(\S+)\s*$", readme, re.MULTILINE)

    version = expected_version or (header_m.group(1) if header_m else "")
    if not version:
        errors.append(f"Missing Version header in {MAIN_FILE}")
    else:
        for label, match in (
            (f"{MAIN_FILE} header Version", header_m),
            ("WPICP_VERSION constant", const_m),
            ("readme.txt Stable tag", stable_m),
        ):
            actual = match.group(1) if match else "<missing>"
            if actual != version:
                errors.append(f"{label} mismatch: expected {version}, got {actual}")

    uri_m = re.search(r"^\s*\*\s*Update URI:\s*(\S+)\s*$", plugin, re.MULTILINE)
    actual_uri = uri_m.group(1) if uri_m else "<missing>"
    if actual_uri != EXPECTED_UPDATE_URI:
        errors.append(f"Update URI must remain {EXPECTED_UPDATE_URI} (got {actual_uri})")

    for field in ("Requires at least", "Requires PHP"):
        pm = re.search(rf"^\s*\*\s*{re.escape(field)}:\s*(\S+)\s*$", plugin, re.MULTILINE)
        rm = re.search(rf"^{re.escape(field)}:\s*(\S+)\s*$", readme, re.MULTILINE)
        pv = pm.group(1) if pm else "<missing>"
        rv = rm.group(1) if rm else "<missing>"
        if pv != rv:
            errors.append(f"{field} mismatch between {MAIN_FILE} ({pv}) and readme.txt ({rv})")

    tested_rm = re.search(r"^Tested up to:\s*(\S+)\s*$", readme, re.MULTILINE)
    tested_pm = re.search(r"^\s*\*\s*Tested up to:\s*(\S+)\s*$", plugin, re.MULTILINE)
    if not tested_rm:
        errors.append("Missing Tested up to header in readme.txt")
    elif tested_pm and tested_pm.group(1) != tested_rm.group(1):
        errors.append(
            f"Tested up to mismatch between {MAIN_FILE} ({tested_pm.group(1)}) and readme.txt ({tested_rm.group(1)})"
        )

    return version or "0.0.0", errors


def validate_file_list(rel_paths: list[str]) -> list[str]:
    """Verify required runtime paths are present and forbidden dev paths are absent."""
    errors: list[str] = []
    rel_set = set(rel_paths)

    for req in RUNTIME_FILES:
        if req not in rel_set:
            errors.append(f"Missing required runtime file: {req}")

    for req_dir in REQUIRED_DIRS:
        if not any(p.startswith(req_dir) for p in rel_paths):
            errors.append(f"Missing required runtime directory content: {req_dir}")

    if "lib/wenpai-admin-ui/php/load.php" not in rel_set:
        errors.append("Missing required vendored kit entrypoint: lib/wenpai-admin-ui/php/load.php")

    for p in rel_paths:
        if (
            any(part.startswith(".") for part in p.split("/"))
            or p in KIT_SKIP
            or any(p.startswith(skip) for skip in KIT_SKIP)
            or any(p.startswith(bad) for bad in FORBIDDEN_PREFIXES)
        ):
            errors.append(f"Forbidden dev path included: {p}")

    return errors


def resolve_zip_time(repo_root: Path) -> tuple[int, int, int, int, int, int]:
    """Resolve deterministic DOS zip timestamp from SOURCE_DATE_EPOCH or git HEAD."""
    epoch_raw = os.environ.get("SOURCE_DATE_EPOCH")
    if not epoch_raw:
        try:
            epoch_raw = subprocess.check_output(
                ["git", "-C", str(repo_root), "show", "-s", "--format=%ct", "HEAD"],
                stderr=subprocess.DEVNULL,
            ).decode("ascii").strip()
        except Exception:
            return FIXED_ZIP_TIME
    epoch = max(int(epoch_raw), 315532800)
    utc = time.gmtime(epoch)
    return (utc.tm_year, utc.tm_mon, utc.tm_mday, utc.tm_hour, utc.tm_min, utc.tm_sec - utc.tm_sec % 2)


def build_zip(files: list[tuple[str, Path]], output_path: Path, zip_time: tuple[int, int, int, int, int, int]) -> str:
    """Write a deterministic zip archive prefixed with wpicp/, verify contents, and emit .sha256."""
    output_path.parent.mkdir(parents=True, exist_ok=True)
    if output_path.exists():
        output_path.unlink()
    with zipfile.ZipFile(output_path, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
        for rel_posix, abs_path in files:
            arcname = f"{PLUGIN_SLUG}/{rel_posix}"
            info = zipfile.ZipInfo(arcname, date_time=zip_time)
            info.create_system = 3
            info.compress_type = zipfile.ZIP_DEFLATED
            is_exec = bool(abs_path.stat().st_mode & 0o111)
            mode = 0o755 if is_exec else 0o644
            info.external_attr = ((0o100000 | mode) & 0xFFFF) << 16
            zf.writestr(info, abs_path.read_bytes(), compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)

    with zipfile.ZipFile(output_path, "r") as zf:
        bad_entries: list[str] = []
        for name in zf.namelist():
            if not name.startswith(f"{PLUGIN_SLUG}/"):
                bad_entries.append(f"unexpected root: {name}")
                continue
            inner = name[len(PLUGIN_SLUG) + 1 :]
            if (
                any(part.startswith(".") for part in inner.split("/"))
                or inner in KIT_SKIP
                or any(inner.startswith(skip) for skip in KIT_SKIP)
                or any(inner.startswith(bad) for bad in FORBIDDEN_PREFIXES)
            ):
                bad_entries.append(name)
        if bad_entries:
            raise RuntimeError(f"Archive verification failed; forbidden entries found: {bad_entries[:5]}")

    digest = hashlib.sha256(output_path.read_bytes()).hexdigest()
    Path(f"{output_path}.sha256").write_text(f"{digest}  {output_path.name}\n", encoding="ascii")
    return digest


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Validate or package WPICP release candidate.")
    parser.add_argument("--check", action="store_true", help="Validate metadata and distributable file list without writing a zip.")
    parser.add_argument("-o", "--output", default=None, help=f"Destination zip path (default: {DEFAULT_OUTPUT}).")
    parser.add_argument("--version", default=None, help="Expected plugin version (default: wpicp.php header Version).")
    parser.add_argument("--output-dir", default=None, help="Optional output directory when --output is omitted.")
    parser.add_argument("--archive-name", default=None, help="Optional archive filename inside --output-dir.")
    args = parser.parse_args(argv)

    repo_root = Path(__file__).resolve().parent.parent
    version, meta_errors = validate_metadata(repo_root, args.version)
    rules = load_distignore(repo_root)
    files = collect_files(repo_root, rules)
    rel_paths = [rel for rel, _ in files]
    total_bytes = sum(path.stat().st_size for _, path in files)

    errors = [*meta_errors, *validate_file_list(rel_paths)]
    if errors:
        for err in errors:
            print(f"ERROR: {err}", file=sys.stderr)
        return 1

    if args.check:
        print(f"OK: version={version}, {len(files)} distributable files, {total_bytes} bytes (prefix {PLUGIN_SLUG}/)")
        return 0

    if args.output:
        out_path = Path(args.output)
    elif args.output_dir:
        archive_name = args.archive_name or f"{PLUGIN_SLUG}-{version}-candidate.zip"
        out_path = Path(args.output_dir) / archive_name
    else:
        out_path = Path(DEFAULT_OUTPUT)

    digest = build_zip(files, out_path, resolve_zip_time(repo_root))
    zip_size = out_path.stat().st_size
    print(f"OK: wrote {out_path} (version={version}, {len(files)} files, {total_bytes} raw bytes, {zip_size} zip bytes, sha256={digest})")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
