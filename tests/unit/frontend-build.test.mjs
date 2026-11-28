import { readFileSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { Script } from 'node:vm';
import { describe, expect, it } from 'vitest';

const root = new URL('../../', import.meta.url);
const report = JSON.parse(readFileSync(new URL('build/vite-assets/report.json', root), 'utf8'));

describe('Vite compatibility and size contracts', () => {
  it('emits only the allowlisted classic assets', () => {
    expect(report.map(item => item.target)).toEqual([
      'catalog/view/javascript/codecart/modules/native-modules.min.js',
      'catalog/view/javascript/codecart/modules/native-modules.min.css'
    ]);
  });

  for (const item of report) {
    it('produces a smaller, source-bound sibling for ' + item.source, () => {
      const source = readFileSync(new URL('upload/' + item.source, root));
      const compiled = readFileSync(new URL('build/vite-assets/' + item.target, root));
      const digest = createHash('sha256').update(source).digest('hex');
      expect(item.sourceSha256).toBe(digest);
      expect(compiled.toString().split('\n')[0]).toContain('sha256:' + digest);
      expect(compiled.length).toBeLessThan(source.length);
      if (item.target.endsWith('.js')) expect(() => new Script(compiled.toString())).not.toThrow();
    });
  }
});
