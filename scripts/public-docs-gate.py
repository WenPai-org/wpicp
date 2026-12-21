#!/usr/bin/env python3
"""Thin wrapper: prefer linuxjoy wenpai-public-docs-gate, else standalone gate."""

from __future__ import annotations

import argparse
import json
import re
import runpy
import subprocess
import sys
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parents[1]
CANDIDATES = (
    Path.home() / "Projects/linuxjoy/scripts/wenpai/wenpai-public-docs-gate.py",
    Path("/Users/feibisi-studio/Projects/linuxjoy/scripts/wenpai/wenpai-public-docs-gate.py"),
)

FORBIDDEN_BASENAMES = {"APPROVAL.md", "HANDOFF.md", "MEMORY.md", "CLAUDE.md"}
FORBIDDEN_DOCS_PREFIXES = (
    "docs/ops/",
    "docs/qa/",
    "docs/release/",
    "docs/audits/",
    "docs/ai-context/",
    "docs/admin-ui-",
    "docs/dev/",
    "docs/plans/",
    "docs/systems/",
)
FORBIDDEN_NAME_RE = re.compile(
    r"(?i)(^|/)("
    r"sop[-_]|packaging\.md|after-gate|changelog-draft|"
    r"feicode-.*approval|release-closeout|full-audit|"
    r"session-brief|write.gate"
    r")"
)
SKIP_DIR_NAMES = {".git", "node_modules", "vendor", "lib", "dist", ".forgejo", ".github"}


def iter_tracked_or_all(cwd: Path) -> list[Path]:
    try:
        out = subprocess.check_output(
            ["git", "-C", str(cwd), "ls-files", "-z"],
            stderr=subprocess.DEVNULL,
        )
        return [cwd / n.decode("utf-8") for n in out.split(b"\0") if n]
    except Exception:
        return [
            p
            for p in cwd.rglob("*")
            if p.is_file()
            and not any(part in SKIP_DIR_NAMES for part in p.relative_to(cwd).parts)
        ]


def classify(rel: str) -> str | None:
    if rel == "docs/README.md":
        return None
    name = Path(rel).name
    if name in FORBIDDEN_BASENAMES:
        return f"forbidden basename {name}"
    if rel.startswith("docs/"):
        for prefix in FORBIDDEN_DOCS_PREFIXES:
            if rel.startswith(prefix):
                return f"internal docs prefix {prefix.rstrip('/')}"
        return "docs/ may only contain README.md on public product repos"
    if FORBIDDEN_NAME_RE.search(rel):
        if name.lower() in {"readme.md", "readme.txt", "license", "license.md"} or rel.startswith("lib/"):
            return None
        return "path looks like an internal runbook"
    return None


def standalone_main(argv: list[str]) -> int:
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument("--cwd", default=str(REPO_ROOT), help="product repo root")
    ap.add_argument("--json", action="store_true")
    args = ap.parse_args(argv)
    cwd = Path(args.cwd).resolve()
    if not cwd.is_dir():
        print(json.dumps({"ok": False, "error": f"not a dir: {cwd}"}), file=sys.stderr)
        return 2

    hits: list[dict[str, str]] = []
    for path in iter_tracked_or_all(cwd):
        rel = path.relative_to(cwd).as_posix()
        parts = Path(rel).parts
        if parts and parts[0] in SKIP_DIR_NAMES:
            continue
        reason = classify(rel)
        if reason:
            hits.append({"path": rel, "reason": reason})
    hits.sort(key=lambda h: h["path"])

    payload = {
        "ok": not hits,
        "command": "public-docs-gate",
        "schema_version": 1,
        "cwd": str(cwd),
        "violations": hits,
        "rule": "docs/ only README.md; no APPROVAL/HANDOFF/SOP/release ledgers in public product trees",
    }
    if args.json or not sys.stdout.isatty():
        print(json.dumps(payload, ensure_ascii=False))
    elif hits:
        print(f"FAIL public-docs-gate ({len(hits)}):", file=sys.stderr)
        for h in hits:
            print(f"  {h['path']}: {h['reason']}", file=sys.stderr)
    else:
        print("OK public-docs-gate")
    return 0 if not hits else 1


def main() -> int:
    extra = sys.argv[1:]
    has_cwd = any(a == "--cwd" or a.startswith("--cwd=") for a in extra)
    for gate in CANDIDATES:
        if gate.is_file():
            forwarded = extra if has_cwd else ["--cwd", str(REPO_ROOT), *extra]
            sys.argv = [str(gate), *forwarded]
            runpy.run_path(str(gate), run_name="__main__")
            return 0
    return standalone_main(extra)


if __name__ == "__main__":
    raise SystemExit(main())
