import { build } from 'vite';
import { createHash } from 'node:crypto';
import { readFile, mkdir, writeFile } from 'node:fs/promises';
import { dirname, basename, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { gzipSync } from 'node:zlib';

const root = fileURLToPath(new URL('../', import.meta.url));
const output = resolve(root, 'build/vite-assets');
const assets = [
  'catalog/view/javascript/codecart/modules/native-modules.js',
  'catalog/view/javascript/codecart/modules/native-modules.css'
];

const report = [];
for (const relative of assets) {
  const source = resolve(root, 'upload', relative);
  const original = await readFile(source);
  const js = relative.endsWith('.js');
  // Only independently loaded CodeCart components. Do not bundle common.js,
  // jQuery, Bootstrap, vendor assets, extension scripts or templates.
  if (!js && /(?:url\s*\(|@import\b)/i.test(original.toString())) {
    throw new Error('CSS has external or relative assets: review before bundling ' + relative);
  }
  const result = await build({
    root,
    configFile: false,
    publicDir: false,
    logLevel: 'warn',
    build: {
      write: false,
      emptyOutDir: false,
      target: 'es2017',
      sourcemap: false,
      minify: true,
      cssMinify: true,
      ...(js ? {
        lib: { entry: source, name: 'CodeCartNativeBundle', formats: ['iife'] }
      } : {
        rolldownOptions: { input: source }
      })
    }
  });
  const outputs = (Array.isArray(result) ? result : [result]).flatMap(bundle => bundle.output);
  const matches = outputs.filter(item => js ? item.type === 'chunk' : item.type === 'asset' && item.fileName.endsWith('.css'));
  if (matches.length !== 1 || (js && outputs.length !== 1)) {
    throw new Error('Unexpected bundle output for ' + relative);
  }
  const item = matches[0];
  if (js && (item.imports.length || item.dynamicImports.length)) {
    throw new Error('Classic script must not require chunks: ' + relative);
  }
  const digest = createHash('sha256').update(original).digest('hex');
  const body = js ? item.code : item.source;
  const compiled = Buffer.concat([
    Buffer.from('/*! CodeCart minified build; source ' + basename(source) + ' sha256:' + digest + ' */\n'),
    Buffer.from(body)
  ]);
  if (compiled.length >= original.length) throw new Error('No size reduction: ' + relative);
  const target = relative.replace(/\.(js|css)$/, '.min.$1');
  const destination = resolve(output, target);
  await mkdir(dirname(destination), { recursive: true });
  await writeFile(destination, compiled);
  report.push({
    source: relative, target, sourceSha256: digest,
    optimizedSha256: createHash('sha256').update(compiled).digest('hex'),
    originalBytes: original.length, optimizedBytes: compiled.length,
    originalGzipBytes: gzipSync(original).length, optimizedGzipBytes: gzipSync(compiled).length
  });
}
await writeFile(resolve(output, 'report.json'), JSON.stringify(report, null, 2) + '\n');
console.table(report.map(({ source, originalBytes, optimizedBytes, originalGzipBytes, optimizedGzipBytes }) =>
  ({ source, originalBytes, optimizedBytes, originalGzipBytes, optimizedGzipBytes })));
