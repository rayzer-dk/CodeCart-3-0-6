#!/usr/bin/env python3
"""Prove complete update overlay restores stale Core and preserves merchant files."""
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path
from package_delta import REQUIRED_REFRESH, core_payload, protected

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    base, target, patch = (root / n for n in ("base.zip", "target.zip", "patch.zip"))
    core = {
        *REQUIRED_REFRESH,
        "upload/index.php", "upload/admin/index.php",
        "upload/admin/controller/catalog/product.php",
        "upload/catalog/model/catalog/product.php",
        "upload/catalog/view/theme/default/template/common/language.twig",
        "upload/catalog/view/theme/default/image/icon.webp",
        "upload/catalog/view/javascript/common.min.js",
        "upload/admin/view/stylesheet/stylesheet.css",
        "upload/catalog/language/en-gb/common/language.php",
        "upload/catalog/view/javascript/font-awesome/webfonts/fa-solid-900-core.woff2",
        "upload/system/library/db/mysqli.php",
        "upload/system/config/codecart_integrity.json",
        "upload/system/storage/vendor/autoload.php",
        "upload/system/storage/vendor/composer/autoload_real.php",
        "upload/system/storage/vendor/twig/twig/src/Environment.php",
        "upload/install/opencart.sql", "upload/image/no_image.webp"
    }
    merchant = {
        "upload/config.php", "upload/admin/config.php", "upload/.htaccess",
        "upload/robots.txt", "upload/favicon.ico", "upload/image/catalog/demo/product.webp",
        "upload/image/cache/product.webp", "upload/system/storage/logs/error.log",
        "upload/system/storage/download/private.pdf", "upload/system/storage/session/customer"
    }
    removed = "upload/catalog/view/old.js"
    custom = "upload/catalog/view/theme/unishop2/custom.twig"
    for filename, changed in ((base, b"old"), (target, b"new")):
        with zipfile.ZipFile(filename, "w") as archive:
            for name in sorted(core):
                archive.writestr(name, b"stock:" + name.encode())
            for name in sorted(merchant):
                archive.writestr(name, changed)
            archive.writestr("README.md", changed)
            archive.writestr("LICENSE", b"unchanged")
            if filename == base:
                archive.writestr(removed, b"legacy")
    cmd = [sys.executable, str(Path(__file__).with_name("package_delta.py")), "--base", str(base), "--target", str(target), "--output", str(patch)]
    subprocess.run(cmd, check=True)
    with zipfile.ZipFile(patch) as archive, zipfile.ZipFile(target) as release:
        assert len(REQUIRED_REFRESH) == 9
        assert all(core_payload(name) for name in core)
        assert all(protected(name) for name in merchant)
        assert core.issubset(archive.namelist())
        assert not merchant.intersection(archive.namelist())
        assert all(archive.read(name) == release.read(name) for name in core)
        assert archive.read("README.md") == b"new"
        assert "LICENSE" not in archive.namelist()
        assert removed in archive.read("REMOVED_FILES_REVIEW.txt").decode()
        # Real overlay semantics: stale or missing Core replaced, unrelated files retained.
        installed = {name: b"old local bytes" for name in core | merchant | {custom, removed}}
        installed.pop("upload/system/storage/vendor/twig/twig/src/Environment.php")
        for name in archive.namelist():
            if name.startswith("upload/"):
                installed[name] = archive.read(name)
        assert all(installed[name] == release.read(name) for name in core)
        assert all(installed[name] == b"old local bytes" for name in merchant | {custom, removed})
    # Protected upgrade package without claiming that the source is a CodeCart release.
    generic = root / "safe_upgrade.zip"
    generic_cmd = [sys.executable, str(Path(__file__).with_name("package_delta.py")), "--target", str(target), "--output", str(generic)]
    subprocess.run(generic_cmd, check=True)
    with zipfile.ZipFile(generic) as archive, zipfile.ZipFile(target) as release:
        assert core.issubset(archive.namelist())
        assert not merchant.intersection(archive.namelist())
        assert all(archive.read(name) == release.read(name) for name in core)
        assert "LICENSE" in archive.namelist()
        assert "not specified" in archive.read("CHANGED_FILES_README.txt").decode()
        assert "REMOVED_FILES_REVIEW.txt" not in archive.namelist()
    with zipfile.ZipFile(target, "w") as archive:
        archive.writestr("upload/system/core.php", b"new")
    assert subprocess.run(cmd, capture_output=True).returncode != 0
    assert subprocess.run(generic_cmd, capture_output=True).returncode != 0
print("PASS: complete Core and vendor overlay restores stale/missing files; merchant files and custom themes preserved; incomplete target rejected.")
