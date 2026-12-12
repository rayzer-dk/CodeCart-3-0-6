#!/usr/bin/env python3
"""Inventory actual bundled frontend files, deduplicate releases, and query OSV.
An upstream advisory is a review item, not proof of exploitability in a patched
local bundle. No advisory is suppressed; a network/response failure is an error.
This is not a full SBOM for generated, extension or arbitrary vendor assets.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import sys
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
OSV = "https://api.osv.dev/v1/querybatch"
SURFACES = ("admin", "catalog", "install")
VERSION = r"(\d+\.\d+\.\d+)"

def inventory(root):
    root = Path(root)
    groups = {}
    unknown = []
    def record(package, path, pattern, role, expected=None):
        relative = path.relative_to(root).as_posix()
        if not path.is_file():
            raise ValueError("Missing bundled component: " + relative)
        data = path.read_bytes()
        match = re.search(pattern, data.decode("utf-8", errors="replace"), re.I)
        if not match:
            unknown.append(relative)
            return
        version = match.group(1)
        if expected is not None and version != expected:
            raise ValueError("Version differs from filename: " + relative)
        component = groups.setdefault((package, version), {
            "ecosystem": "npm", "name": package, "version": version, "files": []
        })
        component["files"].append({"path": relative, "role": role,
                                   "sha256": hashlib.sha256(data).hexdigest()})
    for side in SURFACES:
        base = root / "upload" / side / "view/javascript"
        for package, pattern, glob_pattern, active in (
            ("jquery", r"jQuery v" + VERSION, "jquery-[0-9]*.min.js", "3.8.0"),
            ("jquery-migrate", r"jQuery Migrate v" + VERSION, "jquery-migrate-*.min.js", "3.6.0"),
        ):
            active_found = False
            for path in sorted((base / "jquery").glob(glob_pattern)):
                # The 2.1.1 filename is a loader, not a second jQuery 2.x binary.
                if path.name == "jquery-2.1.1.min.js":
                    shim = path.read_text(encoding="utf-8")
                    if "jquery-3.8.0.min.js" not in shim or "jquery-migrate-3.6.0.min.js" not in shim:
                        raise ValueError("Unexpected compatibility loader: " + str(path))
                    continue
                match = re.fullmatch(re.escape(package) + "-" + VERSION + r"\.min\.js", path.name)
                if not match:
                    unknown.append(path.relative_to(root).as_posix())
                    continue
                version = match.group(1)
                active_found |= version == active
                record(package, path, pattern, "standard" if version == active else "retained", version)
            if not active_found:
                raise ValueError("Standard bundle absent: " + side + "/" + package)
        for file in ("bootstrap.js", "bootstrap.min.js"):
            record("bootstrap", base / "bootstrap/js" / file, r"Bootstrap v" + VERSION,
                   "standard-local-patch" if file.endswith(".min.js") else "source-local-patch")
    base = root / "upload/admin/view/javascript"
    record("summernote", base / "summernote/summernote.js", r"WYSIWYG editor v" + VERSION, "source")
    record("summernote", base / "summernote/summernote.min.js", r"Summernote v" + VERSION, "standard")
    record("codemirror", base / "codemirror/lib/codemirror.js", r'CodeMirror\.version\s*=\s*["\']' + VERSION, "standard")
    record("sortablejs", base / "jquery/Sortable.js", r"Sortable " + VERSION, "standard")
    base = root / "upload/catalog/view/javascript/photoswipe"
    record("photoswipe", base / "photoswipe.umd.min.js", r"PhotoSwipe " + VERSION, "standard")
    record("photoswipe", base / "photoswipe-lightbox.umd.min.js", r"PhotoSwipe Lightbox " + VERSION, "standard")
    ck = root / "upload/admin/view/javascript/editor/ckeditor5/v49.2.1"
    if (ck / "SHA256.json").is_file():
        manifest = json.loads((ck / "SHA256.json").read_text(encoding="utf-8"))
        if manifest.get("version") != "49.2.1" or not manifest.get("files"):
            raise ValueError("Invalid CKEditor vendor manifest")
        for name, digest in manifest["files"].items():
            if name.startswith("/") or ".." in Path(name).parts:
                raise ValueError("Invalid CKEditor vendor path")
            if hashlib.sha256((ck / name).read_bytes()).hexdigest() != digest:
                raise ValueError("CKEditor vendor file mismatch: " + name)
        record("ckeditor5", ck / "ckeditor5.umd.js", r'\bCe=\x60' + VERSION + r'\x60', "optional", "49.2.1")
    return [groups[key] for key in sorted(groups)], sorted(unknown)

def compare(components, response):
    results = response.get("results") if isinstance(response, dict) else None
    if not isinstance(results, list) or len(results) != len(components):
        raise ValueError("Incomplete OSV batch response")
    for component, result in zip(components, results):
        if not isinstance(result, dict):
            raise ValueError("Malformed OSV result")
        if result.get("next_page_token"):
            raise ValueError("OSV returned a paginated result; audit cannot claim completeness")
        advisories = result.get("vulns", [])
        if not isinstance(advisories, list) or any(
            not isinstance(item, dict) or not isinstance(item.get("id"), str)
            for item in advisories
        ):
            raise ValueError("Malformed OSV advisory list")
        component["advisories"] = sorted(set(item["id"] for item in advisories))
        component["status"] = "review-upstream-advisory" if advisories else "none-reported-by-osv"

def query(components):
    body = {"queries": [{"package": {"ecosystem": item["ecosystem"], "name": item["name"]},
                         "version": item["version"]} for item in components]}
    request = urllib.request.Request(OSV, data=json.dumps(body).encode("utf-8"),
                                     headers={"Content-Type": "application/json",
                                              "User-Agent": "CodeCart-dependency-audit/1"})
    with urllib.request.urlopen(request, timeout=30) as response:
        result = json.load(response)
    compare(components, result)

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", default="build/frontend-advisories.json")
    parser.add_argument("--inventory-only", action="store_true")
    args = parser.parse_args()
    output = Path(args.output)
    output.parent.mkdir(parents=True, exist_ok=True)
    report = {"scope": "Selected bundled frontend libraries; upstream versions, not an exploitability verdict",
              "source": OSV, "status": "incomplete", "components": [], "unrecognized_files": []}
    try:
        components, unknown = inventory(ROOT)
        report.update(components=components, unrecognized_files=unknown)
        if unknown:
            raise ValueError("Unrecognized bundled library version(s): " + ", ".join(unknown))
        if args.inventory_only:
            report["status"] = "inventory-only"
        else:
            query(components)
            report["status"] = "checked"
            for item in components:
                if item["advisories"]:
                    print("::warning::Review upstream advisory for " + item["name"] + "@" +
                          item["version"] + ": " + ", ".join(item["advisories"]))
        print("Inventoried", len(components), "unique package versions and",
              sum(len(item["files"]) for item in components), "files")
    except Exception as error:
        report["error"] = str(error)
        print("Frontend advisory audit incomplete: " + str(error), file=sys.stderr)
        return 1
    finally:
        output.write_text(json.dumps(report, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    return 0

if __name__ == "__main__":
    sys.exit(main())
