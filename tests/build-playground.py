#!/usr/bin/env python3
"""Create a self-contained, demo-only WordPress Playground Blueprint bundle.

Usage: python3 tests/build-playground.py [git-ref] [output.zip]
The production WordPress plugin package is deliberately unchanged.
"""
import io
import json
from pathlib import Path
import subprocess
import sys
from zipfile import ZIP_DEFLATED, ZipFile

ROOT = Path(__file__).resolve().parents[1]
PLUGIN_PATHS = [
    "agent-reading-room.php", "uninstall.php", "src", "wordpress",
    "assets", "languages", "LICENSE", "README.md", "README.he.md", "demo",
]
PLUGIN_ZIP = "agent-reading-room-demo-plugin.zip"


def git(*args):
    return subprocess.check_output(["git", "-C", str(ROOT), *args])


def build(ref, output):
    commit = git("rev-parse", "--verify", f"{ref}^{{commit}}").decode().strip()
    plugin = git(
        "archive", "--format=zip", "--prefix=agent-reading-room/",
        commit, *PLUGIN_PATHS,
    )
    blueprint = json.loads(git("show", f"{commit}:demo/blueprint.json"))
    installers = [s for s in blueprint["steps"] if s["step"] == "installPlugin"]
    if len(installers) != 1:
        raise ValueError("Expected exactly one demo plugin installation")
    installers[0]["pluginData"] = {
        "resource": "bundled", "path": f"/{PLUGIN_ZIP}",
    }

    with ZipFile(io.BytesIO(plugin)) as archive:
        assert archive.testzip() is None
        for path in ("seed.php", "guide.php", "register-en.jpg", "register-he.jpg",
                     "pages/pages.json"):
            assert f"agent-reading-room/demo/{path}" in archive.namelist()

    output.parent.mkdir(parents=True, exist_ok=True)
    with ZipFile(output, "w", ZIP_DEFLATED) as archive:
        archive.writestr("blueprint.json", json.dumps(blueprint, indent=2) + "\n")
        archive.writestr(PLUGIN_ZIP, plugin)
    print(f"Built {output} from {commit}")


if __name__ == "__main__":
    if len(sys.argv) > 3:
        raise SystemExit(__doc__)
    build(sys.argv[1] if len(sys.argv) > 1 else "HEAD",
          Path(sys.argv[2]) if len(sys.argv) > 2
          else ROOT / "build/agent-reading-room-playground.zip")
