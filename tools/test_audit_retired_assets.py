"""Ensure the optional external-theme probe never suppresses actual imports."""
from pathlib import Path
from tempfile import TemporaryDirectory
from audit_retired_assets import audit

with TemporaryDirectory() as directory:
    root = Path(directory)
    name = "upload/catalog/controller/product/product.php"
    source = root / name
    source.parent.mkdir(parents=True)
    source.write_text(
        "&& is_file($theme_root . 'js/datetimepicker/moment/moment.min.js')\n"
        "&& is_file($theme_root . 'js/datetimepicker/bootstrap-datetimepicker.min.js')) {\n",
        encoding="utf-8",
    )
    assert audit(root, [name]) == set()
    for asset in ("moment.min.js", "bootstrap-datetimepicker.min.js"):
        with source.open("a", encoding="utf-8") as file:
            file.write("$this->document->addScript('catalog/view/javascript/jquery/datetimepicker/" + asset + "');\n")
        try:
            audit(root, [name])
        except ValueError:
            pass
        else:
            raise AssertionError("Retired import was not blocked")
        source.write_text("", encoding="utf-8")
print("PASS: optional theme existence probes accepted; retired imports blocked")
