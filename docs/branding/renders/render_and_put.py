#!/usr/bin/env python3
"""Render the pages in this directory to docs/screenshots/<name>.webp.

A page takes part when it carries its settings as JSON in an HTML comment:

    render: {"width": 1080, "height": 764, "scale": 2, "quality": 90}

width, height  window size in CSS px; must equal the size set on <body>
scale          device pixel ratio, default 2
quality        WebP quality, default 90

Usage: ./render_and_put.py [name ...]    without names: every page with settings
Needs chromium and ImageMagick 7 (the `magick` command).
"""

import json
import re
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
OUT = HERE.parent.parent / "screenshots"
BROWSERS = ("chromium", "chromium-browser", "google-chrome-stable", "google-chrome")


def settings(page: Path) -> dict | None:
    html = page.read_text(encoding="utf-8")
    found = re.search(r"<!--.*?render:\s*(\{.*?\})\s*-->", html, re.S)
    if not found:
        return None
    try:
        cfg = {"scale": 2, "quality": 90, **json.loads(found[1])}
        size = cfg["width"], cfg["height"]
    except (json.JSONDecodeError, KeyError) as error:
        sys.exit(f"{page.name}: render settings need valid JSON with width and height ({error})")
    body = re.search(r"<body[^>]*width:\s*(\d+)px;\s*height:\s*(\d+)px", html)
    if body and (int(body[1]), int(body[2])) != size:
        sys.exit(f"{page.name}: body is {body[1]}x{body[2]} px, render settings say {size[0]}x{size[1]}")
    return cfg


def run(*command: str) -> None:
    result = subprocess.run(command, capture_output=True, text=True)
    if result.returncode:
        sys.exit(f"{command[0]} failed:\n{result.stderr}")


def render(page: Path, cfg: dict, browser: str, tmp: Path) -> Path:
    png, webp = tmp / f"{page.stem}.png", OUT / f"{page.stem}.webp"
    run(browser, "--headless", "--disable-gpu", "--hide-scrollbars",
        f"--force-device-scale-factor={cfg['scale']}",
        f"--window-size={cfg['width']},{cfg['height']}",
        f"--screenshot={png}", page.as_uri())
    if not png.exists():
        sys.exit(f"{page.name}: {browser} wrote no screenshot")
    run("magick", str(png), "-quality", str(cfg["quality"]), "-define", "webp:method=6", str(webp))
    return webp


def main() -> None:
    browser = next(filter(None, map(shutil.which, BROWSERS)), None)
    if not browser or not shutil.which("magick"):
        sys.exit("chromium and magick (ImageMagick 7) must be on PATH")

    names = [Path(arg).stem for arg in sys.argv[1:]]
    pages = [HERE / f"{name}.html" for name in names] or sorted(HERE.glob("*.html"))
    OUT.mkdir(exist_ok=True)

    with tempfile.TemporaryDirectory() as tmp:
        for page in pages:
            if not page.is_file():
                sys.exit(f"{page.name}: no such page in {HERE}")
            cfg = settings(page)
            if cfg is None:
                if names:
                    sys.exit(f"{page.name}: no render settings comment")
                continue
            webp = render(page, cfg, browser, Path(tmp))
            print(f"{page.name} -> {webp.relative_to(HERE.parents[2])}  "
                  f"({cfg['width'] * cfg['scale']}x{cfg['height'] * cfg['scale']})")


if __name__ == "__main__":
    main()
