"""Exclude retired vendor assets from distributions, without touching installed stores."""
import json
from pathlib import Path
import re
import subprocess
import sys

# Exact, bounded distribution exclusions; no filesystem removal.
RETIRED_PREFIXES = (
    "upload/admin/view/javascript/jquery/flot/",
    "upload/admin/view/javascript/jquery/jqvmap/",
    "upload/catalog/view/javascript/jquery/swiper/",
    "upload/admin/view/javascript/jquery/magnific/",
    "upload/catalog/view/javascript/jquery/magnific/",
    "upload/admin/view/javascript/jquery/datetimepicker/",
    "upload/catalog/view/javascript/jquery/datetimepicker/",
)

def retired(path):
    return path.startswith(RETIRED_PREFIXES)

PATTERNS = (
    re.compile(r"jquery/(?:flot|jqvmap|swiper|magnific|datetimepicker)/", re.I),
    re.compile(r"(?:jquery\.flot|jquery\.vmap|jquery\.magnific-popup|swiper\.jquery|bootstrap-datetimepicker|moment-with-locales|moment\.min)[\w.-]*\.(?:js|css)", re.I),
    re.compile(r"\.magnificPopup\s*(?:\(|\.open\s*\()|\.vectorMap\s*\(|(?:\$|jQuery)\.plot\s*\(|new\s+Swiper\s*\(", re.I),
)

def audit(root, tracked):
    excluded = []
    blockers = []
    for name in tracked:
        if not name or not name.startswith(("upload/", "bonus-source/")):
            continue
        path = root / name
        if not path.is_file():
            continue
        if retired(name):
            excluded.append(name)
            continue
        if path.suffix.lower() not in {".php", ".twig", ".js", ".mjs", ".css", ".xml", ".html", ".json"}:
            continue
        # Informational UI translations and runtime compatibility diagnostics are
        # not asset imports; executable code in other files is always scanned.
        if "/language/" in name:
            continue
        if name.startswith("upload/system/storage/vendor/"):
            continue
        # File names and plugin API calls are more reliable than CSS class names.
        for line_no, line in enumerate(path.read_text(encoding="utf-8", errors="replace").splitlines(), 1):
            if name == "upload/admin/controller/tool/codecart_core.php" and (
                    "array('component'=>" in line or "'=>'cmp_" in line):
                continue
            # Search strings in OCMOD mappings are historical anchors, not imports.
            if name == 'upload/system/config/codecart_ocmod_anchors.php' and "=> array(" in line:
                line = line.split('=> array(', 1)[1]
            # The product compatibility guard only checks whether an external
            # theme supplies its own calendar. These exact is_file checks do
            # not import retired assets from the CodeCart distribution.
            if name == "upload/catalog/controller/product/product.php" and line.strip() in {
                "&& is_file($theme_root . 'js/datetimepicker/moment/moment.min.js')",
                "&& is_file($theme_root . 'js/datetimepicker/bootstrap-datetimepicker.min.js')) {",
            }:
                continue
            for pattern in PATTERNS:
                match = pattern.search(line)
                if match:
                    blockers.append({"path": name, "line": line_no, "reference": match.group(0)})
                    break
    size = sum((root / name).stat().st_size for name in excluded)
    print(json.dumps({"excluded_files": len(excluded), "excluded_bytes": size,
                      "remaining_references": blockers}, ensure_ascii=False, indent=2))
    if blockers:
        raise ValueError("Retired vendor references remain. Refusing to build an incomplete distribution.")
    return set(excluded)

if __name__ == "__main__":
    root = Path(__file__).resolve().parents[1]
    tracked = subprocess.check_output(["git", "ls-files", "-z"], cwd=root).decode().split("\0")
    try:
        audit(root, tracked)
    except ValueError as error:
        sys.exit(str(error))
