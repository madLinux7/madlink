#!/usr/bin/env python3
"""Validate the installed legal skill snapshot without network access or writes."""

from __future__ import annotations

import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess
from urllib.parse import unquote, urlsplit


def reference_tokens(text: str) -> set[str]:
    tokens = set(re.findall(r"\]\(([^\s)]+)\)", text))
    for token in re.findall(r"`([^`\n]+)`", text):
        if "*" in token:
            continue
        if token.startswith(("../", "./", "references/", "https://github.com/")) or "/skills/" in token:
            tokens.add(token)
    tokens.update(re.findall(r"https://github\.com/[^\s`)<]+", text))
    return {token.rstrip(".,;") for token in tokens}


def validate(skills: Path, upstream: Path) -> list[str]:
    resources = skills / "german-legal-resources"
    manifest = json.loads((resources / "manifest.json").read_text())
    revision = manifest["commit"]
    actual_revision = subprocess.check_output(
        ["git", "-C", str(upstream), "rev-parse", "HEAD"], text=True
    ).strip()
    if actual_revision != revision:
        return [f"Upstream HEAD {actual_revision} differs from pinned commit {revision}"]
    entries = set(subprocess.check_output(
        ["git", "-C", str(upstream), "ls-tree", "-r", "-t", "--name-only", revision],
        text=True,
    ).splitlines())
    failures = []
    markdown = [resources / "SOURCE.md"]
    for record in manifest["files"]:
        path = skills / record["local_path"]
        if not path.is_file():
            failures.append(f"Missing file: {path}")
            continue
        if hashlib.sha256(path.read_bytes()).hexdigest() != record["installed_sha256"]:
            failures.append(f"Installed hash mismatch: {path}")
        original = subprocess.check_output(
            ["git", "-C", str(upstream), "show", f'{revision}:{record["upstream_path"]}']
        )
        if hashlib.sha256(original).hexdigest() != record["upstream_sha256"]:
            failures.append(f"Upstream hash mismatch: {path}")
        if path.suffix == ".md":
            markdown.append(path)
    for names in manifest["selection"].values():
        for name in names:
            path = skills / name / "SKILL.md"
            if not path.is_file():
                failures.append(f"Missing skill: {name}")
                continue
            text = path.read_text()
            match = re.match(r"\A---\n(.*?)\n---(?:\n|$)", text, re.S)
            if not match or not re.search(rf"^name: {re.escape(name)}$", match[1], re.M):
                failures.append(f"Invalid skill name/frontmatter: {path}")
            if not match or not re.search(r"^description: .+", match[1], re.M):
                failures.append(f"Missing skill description: {path}")
    agents = skills.parent.parent / "AGENTS.md"
    if agents.exists():
        markdown.append(agents)
    prefix = f'https://github.com/{manifest["repository"]}/'
    for path in markdown:
        text = path.read_text()
        for token in reference_tokens(text):
            parsed = urlsplit(token)
            if token.startswith(prefix):
                tail = token.removeprefix(prefix)
                if not tail.startswith(("blob/", "tree/")):
                    continue
                parts = tail.split("/", 2)
                if len(parts) != 3 or parts[1] != revision:
                    failures.append(f"Unpinned upstream target in {path}: {token}")
                    continue
                target = unquote(urlsplit(parts[2]).path).rstrip("/")
                if target not in entries:
                    failures.append(f"Missing upstream target in {path}: {token}")
            elif parsed.scheme or token.startswith(("#", "/")):
                continue
            elif not (path.parent / unquote(parsed.path)).exists():
                failures.append(f"Missing local target in {path}: {token}")
    return failures


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--upstream-checkout", type=Path, required=True)
    parser.add_argument("--skills-root", type=Path, default=Path(__file__).resolve().parents[2])
    args = parser.parse_args()
    failures = validate(args.skills_root.resolve(), args.upstream_checkout.resolve())
    if failures:
        print("\n".join(failures))
        return 1
    print("PASS: skill metadata, installed/upstream hashes, local paths and pinned GitHub targets.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
