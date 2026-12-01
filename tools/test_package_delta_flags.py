#!/usr/bin/env python3
"""Regression test: an unchanged official flag must overwrite legacy local copies."""
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path
from package_delta import REQUIRED_REFRESH

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    base, target, patch = (root / n for n in ("base.zip", "target.zip", "patch.zip"))
    for filename, changed in ((base, b"old"), (target, b"new")):
        with zipfile.ZipFile(filename, "w") as archive:
            for flag in sorted(REQUIRED_REFRESH):
                archive.writestr(flag, b"stock flag:" + flag.encode())
            archive.writestr("upload/system/core.php", changed)
            archive.writestr("upload/catalog/custom.txt", b"unchanged")
    cmd = [sys.executable, str(Path(__file__).with_name("package_delta.py")), "--base", str(base), "--target", str(target), "--output", str(patch)]
    subprocess.run(cmd, check=True)
    with zipfile.ZipFile(patch) as archive, zipfile.ZipFile(target) as release:
        assert len(REQUIRED_REFRESH) == 9
        assert REQUIRED_REFRESH.issubset(archive.namelist())
        assert all(archive.read(flag) == release.read(flag) for flag in REQUIRED_REFRESH)
        assert archive.read("upload/system/core.php") == b"new"
        assert "upload/catalog/custom.txt" not in archive.namelist()
    with zipfile.ZipFile(target, "w") as archive:
        archive.writestr("upload/system/core.php", b"new")
    assert subprocess.run(cmd, capture_output=True).returncode != 0
print("PASS: nine stock flags always refreshed, unchanged non-flag files omitted, missing target flags rejected.")
