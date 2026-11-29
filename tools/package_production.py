"""Build the merchant distribution without developer tools or local runtime data."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess
import sys
import zipfile
import zlib

from check_documentation_archive import check as check_documentation_archive
from audit_retired_assets import audit as audit_retired_assets, retired


def verified_vite_assets(root):
    report_path = root / 'build/vite-assets/report.json'
    if not report_path.is_file():
        return set()
    report = json.loads(report_path.read_text(encoding='utf-8'))
    allowed = {'catalog/view/javascript/codecart/modules/native-modules.js',
               'catalog/view/javascript/codecart/modules/native-modules.css'}
    if len(report) != len(allowed) or {entry['source'] for entry in report} != allowed:
        raise ValueError('Invalid verified Vite report')
    selected = set()
    for entry in report:
        source = entry['source']
        asset = Path(source)
        target = asset.with_suffix('.min' + asset.suffix).as_posix()
        if entry['target'] != target:
            raise ValueError('Unexpected Vite target: ' + target)
        original = (root / 'upload' / source).read_bytes()
        optimized = (root / 'upload' / target).read_bytes()
        marker = ('/*! CodeCart minified build; source ' + asset.name +
                  ' sha256:' + entry['sourceSha256'] + ' */').encode('ascii')
        if (hashlib.sha256(original).hexdigest() != entry['sourceSha256']
                or hashlib.sha256(optimized).hexdigest() != entry['optimizedSha256']
                or not optimized.startswith(marker)
                or len(optimized) >= len(original)):
            raise ValueError('Stale Vite asset: ' + target)
        selected.add('upload/' + target)
    return selected


def build(root, output):
    # Bundle current documentation sources (the repository copy may predate newer guides).
    subprocess.run([sys.executable, str(root / 'tools/package_documentation.py')], cwd=root, check=True)
    # Documentation ZIP is a derived source artifact: verify every member before
    # including it. Its checksum must be refreshed in the deployed integrity
    # manifest, never silently accepted from a stale repository copy.
    documentation_errors = check_documentation_archive(root)
    if documentation_errors:
        raise ValueError('Documentation archive verification failed: ' + '; '.join(documentation_errors))
    # Build-time only: ship pinned Workbox locally, never fetch its code in a visitor browser.
    # The storefront remains inactive until a complete production archive is deployed.
    subprocess.run(['node', str(root / 'tools/vendor_workbox.mjs')], cwd=root, check=True)
    workbox = root / 'upload/catalog/view/javascript/codecart/workbox/v7.4.1'
    if not (workbox / 'SHA256.json').is_file():
        raise ValueError('Verified Workbox runtime is missing')
    # Documentation ZIP is derived from tracked sources and has just been rebuilt.
    # Refresh the signed-off file hash manifest AFTER every generated asset exists.
    # Every other file is still checked byte-for-byte by the packaging guard below.
    subprocess.run(['php', str(root / 'tools/refresh_integrity.php')], cwd=root, check=True)
    tracked = subprocess.check_output(
        ['git', 'ls-files', '-z'], cwd=root).decode('utf-8').split('\0')
    excluded = audit_retired_assets(root, tracked)
    selected = set()
    root_docs = {'LICENSE', 'README.md', 'README.uk.md', 'README_FIRST.txt',
                 'composer.json', 'composer.lock', 'THIRD_PARTY_DEPENDENCIES.json'}
    for name in tracked:
        if name not in excluded and name and (name.startswith(('upload/', 'documentation/')) or name in root_docs
                     or (name.startswith('bonuses/') and name.endswith('.ocmod.zip'))):
            if (root / name).is_file():
                selected.add(name)
    selected.update(p.relative_to(root).as_posix() for p in workbox.rglob('*') if p.is_file())
    # Include exact browser-tested Vite siblings when their report is supplied.
    selected.update(verified_vite_assets(root))
    # Include newly prepared documentation before committing a release.
    selected.update(p.relative_to(root).as_posix() for p in (root / 'documentation').rglob('*') if p.is_file())
    selected.update(n for n in root_docs if (root / n).is_file())
    vendor = root / 'upload/system/storage/vendor'
    if not (vendor / 'autoload.php').is_file():
        raise ValueError('Run composer install --no-dev before packaging')
    selected.update(p.relative_to(root).as_posix() for p in vendor.rglob('*') if p.is_file())
    forbidden = re.compile(r'(^|/)(\.env(?:\..*)?|[^/]*\.(?:bak|old|tmp))$')
    for name in selected:
        if retired(name):
            raise ValueError('Retired vendor in production archive: ' + name)
        if name in {'upload/config.php', 'upload/admin/config.php'} or forbidden.search(name) or (root / name).is_symlink():
            raise ValueError('Unsafe package entry: ' + name)
        if name.startswith('upload/system/storage/') and not name.startswith('upload/system/storage/vendor/'):
            leaf = name.removeprefix('upload/system/storage/')
            if leaf.split('/')[0] in {'cache', 'logs', 'session', 'download', 'upload', 'modification'} and not leaf.endswith('/index.html'):
                raise ValueError('Runtime data in package: ' + name)
    source = (root / 'upload/index.php').read_text(encoding='utf-8')
    version = re.search(r"CODECART_PACKAGE_BUILD'\s*,\s*'([0-9]+\.[0-9]+\.[0-9]+)'", source)
    if not version:
        raise ValueError('Invalid package build')
    output.mkdir(parents=True, exist_ok=True)
    release = re.search(r"define\('VERSION'\s*,\s*'([0-9]+(?:\.[0-9]+){3})'\)", source)
    if not release:
        raise ValueError('Invalid CodeCart four-part version')
    archive = output / ('CodeCart_PRO_v' + release[1] + '_Build-' + version[1] + '_full.zip')
    if archive.exists():
        raise ValueError('Refusing to overwrite an existing release: ' + str(archive))
    manifest = json.loads((root / 'upload/system/config/codecart_integrity.json').read_text(encoding='utf-8'))
    if manifest.get('package_build') != version[1]:
        raise ValueError('Integrity manifest package build is stale')
    derived_documentation = 'admin/view/documentation/CodeCart_PRO_Documentation.zip'
    if derived_documentation not in manifest['files']:
        raise ValueError('Documentation ZIP is missing from the integrity manifest')
    # The generated documentation has just been verified against current sources.
    # Update only its digest; every other shipped Core file remains checked against
    # the original curated manifest without any exceptions.
    manifest['files'][derived_documentation] = hashlib.sha256(
        (root / 'upload' / derived_documentation).read_bytes()
    ).hexdigest()
    deployed_integrity = (
        json.dumps(manifest, indent=4, ensure_ascii=False) + '\n'
    ).encode('utf-8')
    for name, digest in manifest['files'].items():
        if 'upload/' + name not in selected or hashlib.sha256((root / 'upload' / name).read_bytes()).hexdigest() != digest:
            raise ValueError('Integrity mismatch: ' + name)
    source_commit = subprocess.check_output(
        ['git', 'rev-parse', 'HEAD'], cwd=root).decode('ascii').strip()
    entries = {}
    with zipfile.ZipFile(archive, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for name in sorted(selected):
            data = (deployed_integrity if name == 'upload/system/config/codecart_integrity.json'
                    else (root / name).read_bytes())
            digest = hashlib.sha256(data).hexdigest()
            relative = name.removeprefix('upload/')
            if name.startswith('upload/') and relative in manifest['files'] and digest != manifest['files'][relative]:
                raise ValueError('Source changed during packaging: ' + name)
            entry = zipfile.ZipInfo(name, date_time=(1980, 1, 1, 0, 0, 0))
            entry.create_system = 3
            entry.external_attr = 0o100644 << 16
            z.writestr(entry, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
            entries[name] = {'sha256': digest, 'size': len(data)}
    with zipfile.ZipFile(archive) as z:
        if z.testzip():
            raise ValueError('ZIP verification failed')
        if z.namelist() != sorted(entries):
            raise ValueError('ZIP entry manifest mismatch')
        for name, expected in entries.items():
            data = z.read(name)
            if len(data) != expected['size'] or hashlib.sha256(data).hexdigest() != expected['sha256']:
                raise ValueError('ZIP content mismatch: ' + name)
    digest = hashlib.sha256(archive.read_bytes()).hexdigest()
    release_manifest = {
        'archive': archive.name,
        'archive_sha256': digest,
        'package_build': version[1],
        'source_commit': source_commit,
        'compression': {'method': 'deflate', 'level': 9, 'python': sys.version.split()[0], 'zlib': zlib.ZLIB_RUNTIME_VERSION},
        'files': entries,
    }
    archive.with_suffix('.zip.manifest.json').write_text(
        json.dumps(release_manifest, indent=2, ensure_ascii=False) + '\n', encoding='utf-8', newline='\n')
    archive.with_suffix('.zip.sha256').write_text(digest + '  ' + archive.name + '\n', encoding='utf-8', newline='\n')
    print(str(archive))
    print(str(len(selected)) + ' files; SHA256 ' + digest)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output', type=Path, required=True)
    args = parser.parse_args()
    build(Path(__file__).resolve().parent.parent, args.output.resolve())
, r'.min.\1', source)
            if entry['target'] != target:
                raise ValueError('Unexpected Vite target: ' + target)
            original = (root / 'upload' / source).read_bytes()
            optimized = (root / 'upload' / target).read_bytes()
            if (hashlib.sha256(original).hexdigest() != entry['sourceSha256']
                    or hashlib.sha256(optimized).hexdigest() != entry['optimizedSha256']
                    or len(optimized) >= len(original)):
                raise ValueError('Stale Vite asset: ' + target)
            selected.add('upload/' + target)
    # Include newly prepared documentation before committing a release.
    selected.update(p.relative_to(root).as_posix() for p in (root / 'documentation').rglob('*') if p.is_file())
    selected.update(n for n in root_docs if (root / n).is_file())
    vendor = root / 'upload/system/storage/vendor'
    if not (vendor / 'autoload.php').is_file():
        raise ValueError('Run composer install --no-dev before packaging')
    selected.update(p.relative_to(root).as_posix() for p in vendor.rglob('*') if p.is_file())
    forbidden = re.compile(r'(^|/)(\.env(?:\..*)?|[^/]*\.(?:bak|old|tmp))$')
    for name in selected:
        if retired(name):
            raise ValueError('Retired vendor in production archive: ' + name)
        if name in {'upload/config.php', 'upload/admin/config.php'} or forbidden.search(name) or (root / name).is_symlink():
            raise ValueError('Unsafe package entry: ' + name)
        if name.startswith('upload/system/storage/') and not name.startswith('upload/system/storage/vendor/'):
            leaf = name.removeprefix('upload/system/storage/')
            if leaf.split('/')[0] in {'cache', 'logs', 'session', 'download', 'upload', 'modification'} and not leaf.endswith('/index.html'):
                raise ValueError('Runtime data in package: ' + name)
    source = (root / 'upload/index.php').read_text(encoding='utf-8')
    version = re.search(r"CODECART_PACKAGE_BUILD'\s*,\s*'([0-9]+\.[0-9]+\.[0-9]+)'", source)
    if not version:
        raise ValueError('Invalid package build')
    output.mkdir(parents=True, exist_ok=True)
    release = re.search(r"define\('VERSION'\s*,\s*'([0-9]+(?:\.[0-9]+){3})'\)", source)
    if not release:
        raise ValueError('Invalid CodeCart four-part version')
    archive = output / ('CodeCart_PRO_v' + release[1] + '_Build-' + version[1] + '_full.zip')
    if archive.exists():
        raise ValueError('Refusing to overwrite an existing release: ' + str(archive))
    manifest = json.loads((root / 'upload/system/config/codecart_integrity.json').read_text(encoding='utf-8'))
    if manifest.get('package_build') != version[1]:
        raise ValueError('Integrity manifest package build is stale')
    derived_documentation = 'admin/view/documentation/CodeCart_PRO_Documentation.zip'
    if derived_documentation not in manifest['files']:
        raise ValueError('Documentation ZIP is missing from the integrity manifest')
    # The generated documentation has just been verified against current sources.
    # Update only its digest; every other shipped Core file remains checked against
    # the original curated manifest without any exceptions.
    manifest['files'][derived_documentation] = hashlib.sha256(
        (root / 'upload' / derived_documentation).read_bytes()
    ).hexdigest()
    deployed_integrity = (
        json.dumps(manifest, indent=4, ensure_ascii=False) + '\n'
    ).encode('utf-8')
    for name, digest in manifest['files'].items():
        if 'upload/' + name not in selected or hashlib.sha256((root / 'upload' / name).read_bytes()).hexdigest() != digest:
            raise ValueError('Integrity mismatch: ' + name)
    source_commit = subprocess.check_output(
        ['git', 'rev-parse', 'HEAD'], cwd=root).decode('ascii').strip()
    entries = {}
    with zipfile.ZipFile(archive, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for name in sorted(selected):
            data = (deployed_integrity if name == 'upload/system/config/codecart_integrity.json'
                    else (root / name).read_bytes())
            digest = hashlib.sha256(data).hexdigest()
            relative = name.removeprefix('upload/')
            if name.startswith('upload/') and relative in manifest['files'] and digest != manifest['files'][relative]:
                raise ValueError('Source changed during packaging: ' + name)
            entry = zipfile.ZipInfo(name, date_time=(1980, 1, 1, 0, 0, 0))
            entry.create_system = 3
            entry.external_attr = 0o100644 << 16
            z.writestr(entry, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
            entries[name] = {'sha256': digest, 'size': len(data)}
    with zipfile.ZipFile(archive) as z:
        if z.testzip():
            raise ValueError('ZIP verification failed')
        if z.namelist() != sorted(entries):
            raise ValueError('ZIP entry manifest mismatch')
        for name, expected in entries.items():
            data = z.read(name)
            if len(data) != expected['size'] or hashlib.sha256(data).hexdigest() != expected['sha256']:
                raise ValueError('ZIP content mismatch: ' + name)
    digest = hashlib.sha256(archive.read_bytes()).hexdigest()
    release_manifest = {
        'archive': archive.name,
        'archive_sha256': digest,
        'package_build': version[1],
        'source_commit': source_commit,
        'compression': {'method': 'deflate', 'level': 9, 'python': sys.version.split()[0], 'zlib': zlib.ZLIB_RUNTIME_VERSION},
        'files': entries,
    }
    archive.with_suffix('.zip.manifest.json').write_text(
        json.dumps(release_manifest, indent=2, ensure_ascii=False) + '\n', encoding='utf-8', newline='\n')
    archive.with_suffix('.zip.sha256').write_text(digest + '  ' + archive.name + '\n', encoding='utf-8', newline='\n')
    print(str(archive))
    print(str(len(selected)) + ' files; SHA256 ' + digest)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output', type=Path, required=True)
    args = parser.parse_args()
    build(Path(__file__).resolve().parent.parent, args.output.resolve())
