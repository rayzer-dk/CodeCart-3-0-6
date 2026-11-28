import { createHash } from 'node:crypto';
import { readFile, writeFile } from 'node:fs/promises';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../', import.meta.url));
const output = resolve(root, 'build/vite-assets');
const report = JSON.parse(await readFile(resolve(output, 'report.json'), 'utf8'));
const allowed = ['catalog/view/javascript/codecart/modules/native-modules.js',
  'catalog/view/javascript/codecart/modules/native-modules.css'];
const sha256 = data => createHash('sha256').update(data).digest('hex');
if (process.env.CI !== '1' && process.env.CI !== 'true') {
  throw new Error('This staging command is for the isolated browser QA checkout only');
}
if (report.length !== allowed.length) throw new Error('Unexpected asset count');
const staged = [];
for (const source of allowed) {
  const target = source.replace(/\.(js|css)$/, '.min.$1');
  const entry = report.find(item => item.source === source && item.target === target);
  if (!entry) throw new Error('Missing expected asset: ' + source);
  const original = await readFile(resolve(root, 'upload', source));
  const compiled = await readFile(resolve(output, target));
  if (sha256(original) !== entry.sourceSha256 || sha256(compiled) !== entry.optimizedSha256 ||
      compiled.length >= original.length) {
    throw new Error('Stale or invalid generated asset: ' + target);
  }
  staged.push([resolve(root, 'upload', target), compiled]);
}
for (const [destination, bytes] of staged) {
  try {
    await writeFile(destination, bytes, { flag: 'wx' });
  } catch (error) {
    if (error.code !== 'EEXIST' || !(await readFile(destination)).equals(bytes)) throw error;
  }
}
console.log('Verified minified siblings staged for HTTP and PHP compatibility QA.');
