"""Prepare the PHP 8.2 runtime migration in an isolated CI checkout."""
import json
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[1]

def load(path):
    return (ROOT / path).read_text(encoding="utf-8")

def save(path, text):
    (ROOT / path).write_text(text, encoding="utf-8", newline="\n")

def replace(path, old, new):
    text = load(path)
    if old not in text:
        raise RuntimeError(f"Expected migration anchor missing: {path}: {old}")
    save(path, text.replace(old, new))

manifest = json.loads(load("composer.json"))
if manifest["require"]["php"] != ">=8.1 <8.6":
    raise RuntimeError("Unexpected PHP baseline; review migration rather than overwrite")
manifest["require"]["php"] = ">=8.2 <8.6"
manifest["require"]["symfony/filesystem"] = "7.4.25"
manifest["require"]["twig/twig"] = "3.31.1"
# Resolve future lock files against the minimum supported PHP, not the CI runner's maximum.
manifest["config"]["platform"] = {"php": "8.2.0"}
save("composer.json", json.dumps(manifest, indent=2, ensure_ascii=False) + "\n")

for path in (
    "upload/system/startup.php",
    "upload/install/cli_install.php",
    "upload/install/controller/install/step_2.php",
    "upload/install/controller/upgrade/upgrade.php",
    "upload/system/library/codecart/src/Preflight.php",
    "upload/admin/controller/tool/codecart_core.php",
):
    replace(path, "'8.1.0'", "'8.2.0'")
replace("upload/system/startup.php", "PHP 8.1+ Required", "PHP 8.2+ Required")
replace("upload/install/cli_install.php", "8.1, 8.2, 8.3, 8.4 or 8.5", "8.2, 8.3, 8.4 or 8.5")
replace("upload/install/view/template/install/step_2.twig", "8.1 / 8.2 / 8.3 / 8.4 / 8.5", "8.2 / 8.3 / 8.4 / 8.5")
for locale in ("en-gb", "ru-ru", "uk-ua"):
    for page in ("install/step_2.php", "upgrade/upgrade.php"):
        replace(f"upload/install/language/{locale}/{page}", "8.1, 8.2, 8.3, 8.4", "8.2, 8.3, 8.4")

for path in ("upload/admin/controller/tool/codecart_core.php", "tests/core_about_component_versions_smoke.php"):
    replace(path, "6.4.50", "7.4.25")
replace("upload/admin/controller/tool/codecart_core.php", "'codecart'=>'3.31.0'", "'codecart'=>'3.31.1'")
replace("phpcs.phpcompatibility.xml.dist", "8.1-8.5", "8.2-8.5")
for path in sorted(ROOT.glob("phpstan*.neon.dist")):
    original = load(path.relative_to(ROOT))
    if "phpVersion: 80100" in original:
        save(path.relative_to(ROOT), original.replace("phpVersion: 80100", "phpVersion: 80200"))

# Only update explicit CodeCart support ranges in active documentation and first-party diagnostics.
# Do not rewrite historical changelogs, upstream compatibility facts, or vendor sources.
paths = subprocess.check_output(["git", "ls-files", "-z"], cwd=ROOT).decode().split("\0")
for path in paths:
    if not path:
        continue
    if not (
        path in ("README.md", "README.uk.md", "README_FIRST.txt", "AGENTS.md", "rector.php",
                 "upload/admin/controller/tool/codecart_core.php",
                 "upload/system/library/codecart/src/Preflight.php",
                 "upload/install/controller/upgrade/upgrade.php")
        or path.startswith("upload/admin/language/") and path.endswith("/tool/codecart_core.php")
        or path.startswith("documentation/") and path.endswith(".md")
           and any(key in Path(path).name.upper() for key in ("INSTALL", "COMPATIBILITY", "REQUIREMENT"))
           and not any(char.isdigit() for char in Path(path).stem)
    ):
        continue
    original = load(path)
    updated = original
    for before, after in (
        ("PHP 8.1–8.5", "PHP 8.2–8.5"), ("PHP 8.1–8.3", "PHP 8.2–8.3"),
        ("PHP 8.1-8.5", "PHP 8.2-8.5"), ("PHP 8.1-8.3", "PHP 8.2-8.3"),
        ("PHP 8.1+", "PHP 8.2+"), ("PHP 8.1, 8.2, 8.3, 8.4", "PHP 8.2, 8.3, 8.4"),
        ("PHP >= 8.1", "PHP >= 8.2"), ("PHP ≥ 8.1", "PHP ≥ 8.2"),
        ("Symfony Filesystem 6.4.50", "Symfony Filesystem 7.4.25"),
        ("Twig 3.31.0", "Twig 3.31.1"),
    ):
        updated = updated.replace(before, after)
    if updated != original:
        save(path, updated)

print("Prepared minimum PHP 8.2, Symfony Filesystem 7.4.25 and Twig 3.31.1.")
