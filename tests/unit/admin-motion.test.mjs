import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { describe, expect, it, vi } from 'vitest';

const source = readFileSync(new URL('../../upload/admin/view/javascript/codecart-admin-motion.js', import.meta.url), 'utf8');

function fixture(mode = 'balanced', reduced = false) {
  const classes = new Set();
  const row = {
    classList: {
      contains: name => classes.has(name),
      add: name => classes.add(name),
      remove: name => classes.delete(name)
    },
    offsetWidth: 100
  };
  const document = { documentElement: { getAttribute: () => mode } };
  const window = {
    matchMedia: () => ({ matches: reduced }),
    setTimeout: (fn, ms) => setTimeout(fn, ms),
    clearTimeout: id => clearTimeout(id)
  };
  runInNewContext(source, { window, document });
  return { api: window.CodeCartAdminMotion, classes, node: { closest: () => row } };
}

describe('actual admin motion component', () => {
  it('respects the disabled setting and reduced motion preference', () => {
    for (const args of [['off', false], ['balanced', true]]) {
      const { api, classes, node } = fixture(...args);
      expect(api.enabled()).toBe(false);
      api.flashRow(node);
      expect(classes.size).toBe(0);
    }
  });

  it('restarts feedback for repeated saves and clears it after the latest save', () => {
    vi.useFakeTimers();
    try {
      const { api, classes, node } = fixture();
      expect(api.enabled()).toBe(true);
      api.flashRow(node);
      expect(classes.has('ccp-motion-row-saved')).toBe(true);
      vi.advanceTimersByTime(2000);
      api.flashRow(node);
      vi.advanceTimersByTime(800);
      expect(classes.has('ccp-motion-row-saved')).toBe(true);
      vi.advanceTimersByTime(2000);
      expect(classes.has('ccp-motion-row-saved')).toBe(false);
    } finally { vi.useRealTimers(); }
  });

  it('does not animate order preview rows or missing elements', () => {
    const { api, classes, node } = fixture();
    classes.add('ccp-order-preview-row');
    api.flashRow(node);
    api.flashRow(null);
    expect(classes.has('ccp-motion-row-saved')).toBe(false);
  });
});
