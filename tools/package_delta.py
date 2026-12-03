#!/usr/bin/env python3
"""Build a verified complete core update overlay between official release ZIPs."""
from __future__ import annotations

import argparse
from copy import copy
import hashlib
import zipfile
from pathlib import Path


REQUIRED_REFRESH = {
    f"upload/{area}/language/{locale}/{locale}.png"
    for area in ("admin", "catalog", "install")
    for locale in ("en-gb", "ru-ru", "uk-ua")
}


def protected(name: str) -> bool:
    """Never include live configuration, merchant media or runtime storage in an update."""
    return (
        name in {"upload/config.php", "upload/admin/config.php",
                 "upload/.htaccess", "upload/robots.txt", "upload/favicon.ico"}
        or name.startswith(("upload/image/catalog/", "upload/image/cache/"))
        or (name.startswith("upload/system/storage/")
            and not name.startswith("upload/system/storage/vendor/"))
    )


def core_payload(name: str) -> bool:
    # Entire shipped application tree, not extension or filename heuristics:
    # controllers/models, images, fonts, languages, CSS/JS, installers and all vendor.
    return name.startswith("upload/") and not protected(name)


def digest(zf: zipfile.ZipFile, name: str) -> str:
    result = hashlib.sha256()
    with zf.open(name, "r") as entry:
        for chunk in iter(lambda: entry.read(1024 * 1024), b""):
            result.update(chunk)
    return result.hexdigest()


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--base", type=Path, help="Optional official baseline; omit for a source-independent protected core overlay")
    parser.add_argument("--target", type=Path, required=True)
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()
    with zipfile.ZipFile(args.base or args.target) as baseline, zipfile.ZipFile(args.target) as release:
        if baseline.testzip() is not None or release.testzip() is not None:
            raise ValueError("Corrupted base or release archive")
        old = {i.filename: i for i in baseline.infolist() if not i.is_dir()}
        new = {i.filename: i for i in release.infolist() if not i.is_dir()}
        if len(new) != sum(not i.is_dir() for i in release.infolist()):
            raise ValueError("Duplicate entries in target release")
        required = {name for name in new if core_payload(name)}
        missing = REQUIRED_REFRESH - required
        if missing:
            raise ValueError("Missing stock flags in target release: " + ", ".join(sorted(missing)))
        if not {"upload/system/storage/vendor/autoload.php",
                "upload/system/config/codecart_integrity.json",
                "upload/index.php", "upload/admin/index.php"}.issubset(required):
            raise ValueError("Incomplete target application or vendor")
        # Include every shipped core file even when unchanged between official releases.
        # A partial Composer tree is unsafe when activated in external DIR_STORAGE.
        changed = []
        for name, info in new.items():
            if protected(name):
                continue
            previous = old.get(name)
            if args.base is None or name in required or previous is None or info.file_size != previous.file_size or digest(release, name) != digest(baseline, name):
                changed.append(name)
        deleted = sorted(name for name in set(old) - set(new) if not protected(name))
        args.output.parent.mkdir(parents=True, exist_ok=True)
        with zipfile.ZipFile(args.output, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=8) as patch:
            for name in sorted(changed):
                # Writing a ZipInfo mutates its offsets and CRC metadata.
                patch.writestr(copy(new[name]), release.read(name))
            info = (
                "CodeCart PRO complete Core update overlay (historical changed_files filename)\n"
                f"Base: {args.base.name if args.base else 'not specified (protected Core overlay)'}\n"
                f"Target: {args.target.name}\n"
                f"Application files to overwrite: {len(required)}\n"
                f"Total payload files: {len(changed)}\n"
                f"Removed files for manual review: {len(deleted)}\n"
                "Back up the files and database, enable maintenance, overwrite all supplied upload/ files.\n"
                "All shipped Core files, assets and the complete Composer vendor tree are included.\n"
                "Live config, root .htaccess/robots.txt/favicon.ico, image/catalog, image/cache and non-vendor storage are excluded.\n"
                "Do not remove existing merchant or third-party files. Review removed files manually.\n"
                "Run the authenticated UPDATE or Repair installer and refresh Modifications.\n"
                "Only the full target archive is independently deployable for a new installation.\n"
                "A source-independent overlay is not a guarantee of migration compatibility; verify the installed version and use a staging copy first.\n"
            )
            patch.writestr("CHANGED_FILES_README.txt", info)
            if deleted:
                patch.writestr("REMOVED_FILES_REVIEW.txt", "\n".join(deleted) + "\n")
        with zipfile.ZipFile(args.output) as check:
            bad = check.testzip()
            if bad:
                raise ValueError("Update archive failed validation: " + bad)
            actual = set(check.namelist()) - {"CHANGED_FILES_README.txt", "REMOVED_FILES_REVIEW.txt"}
            if actual != set(changed) or not required.issubset(actual):
                raise ValueError("Incomplete update archive")
            if any(protected(name) for name in actual):
                raise ValueError("Protected file in update archive")
            for name in actual:
                if digest(check, name) != digest(release, name):
                    raise ValueError("Update file differs from target: " + name)
        print(f"Update ready: {args.output.name}; core={len(required)}, payload={len(changed)}, removed={len(deleted)}")


if __name__ == "__main__":
    main()
