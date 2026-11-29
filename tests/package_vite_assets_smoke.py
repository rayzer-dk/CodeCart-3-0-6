import hashlib
import json
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'tools'))
from package_production import verified_vite_assets

def sha(data):
    return hashlib.sha256(data).hexdigest()

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    assert verified_vite_assets(root) == set()
    report = []
    for ext in ('.js', '.css'):
        source = 'catalog/view/javascript/codecart/modules/native-modules' + ext
        target = source[:-len(ext)] + '.min' + ext
        original = b'a' * 1024
        compiled = ('/*! CodeCart minified build; source ' + Path(source).name + ' sha256:' + sha(original) + ' */').encode() + b'\n/* test */'
        for path, data in ((source, original), (target, compiled)):
            file = root / 'upload' / path
            file.parent.mkdir(parents=True, exist_ok=True)
            file.write_bytes(data)
        report.append(dict(source=source, target=target, sourceSha256=sha(original), optimizedSha256=sha(compiled)))
    path = root / 'build/vite-assets/report.json'
    path.parent.mkdir(parents=True)
    path.write_text(json.dumps(report), encoding='utf-8')
    assert verified_vite_assets(root) == {'upload/' + entry['target'] for entry in report}
    (root / 'upload' / report[0]['target']).write_bytes(b'wrong')
    try:
        verified_vite_assets(root)
    except ValueError:
        pass
    else:
        raise AssertionError('Corrupt optimized asset accepted')
print('PASS: verified Vite siblings, source markers and tamper rejection')
