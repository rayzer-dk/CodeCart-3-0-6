#!/usr/bin/env bash
# Rebuild first-party stylesheet.min.css files from stylesheet.css.
# Requires Node.js. Exact CLI versions are pinned for reproducible release builds.
# CSS: Lightning CSS CLI 1.33.0; JS: Terser 5.51.4.
# The source SHA-256 marker is checked by tools/release_check.php.
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
# The native Lightning CSS binary reports its own internal version, not
# the published npm package version. Verify installed metadata, then run
# only the binaries from this isolated, explicitly pinned installation.
tool_dir="$(mktemp -d)"
trap 'rm -rf "$tool_dir"' EXIT
npm install --prefix "$tool_dir" --no-audit --no-fund --save-exact lightningcss-cli@1.33.0 terser@5.51.4
node - "$tool_dir" <<'NODE'
const path = require('node:path');
const fs = require('node:fs');
const root = process.argv[2];
for (const [name, expected] of [['lightningcss-cli', '1.33.0'], ['terser', '5.51.4']]) {
  const pkg = JSON.parse(fs.readFileSync(path.join(root, 'node_modules', name, 'package.json'), 'utf8'));
  if (pkg.name !== name || pkg.version !== expected) {
    throw new Error(name + ': expected ' + expected + ', got ' + pkg.version);
  }
  console.log(name + ' npm package ' + pkg.version);
}
NODE
css_bin="$tool_dir/node_modules/.bin/lightningcss"
js_bin="$tool_dir/node_modules/.bin/terser"
test -x "$css_bin" && test -x "$js_bin"
"$css_bin" --version
"$js_bin" --version
for path in catalog/view/theme/codecart/stylesheet catalog/view/theme/default/stylesheet admin/view/stylesheet; do
  dir="$root/upload/$path"
  [ -f "$dir/stylesheet.css" ] || continue
  hash="$(sha256sum "$dir/stylesheet.css" | awk '{print $1}')"
  tmp="$(mktemp)"
  "$css_bin" --minify "$dir/stylesheet.css" -o "$tmp"
  { printf '/*! CodeCart minified build; source stylesheet.css sha256:%s */\n' "$hash"; cat "$tmp"; } > "$dir/stylesheet.min.css"
  rm -f "$tmp"
  echo "built $path/stylesheet.min.css"
done

# Rebuild the common JavaScript variants used by the minification settings.
for side in admin catalog; do
  dir="$root/upload/$side/view/javascript"
  hash="$(sha256sum "$dir/common.js" | awk '{print $1}')"
  tmp="$(mktemp)"
  "$js_bin" "$dir/common.js" --compress --mangle --comments some --output "$tmp"
  { printf '/*! CodeCart minified build; source common.js sha256:%s */\n' "$hash"; cat "$tmp"; } > "$dir/common.min.js"
  rm -f "$tmp"
  echo "built $side/view/javascript/common.min.js"
done
