const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const list = fs.readFileSync(path.join(__dirname, '../upload/admin/view/template/sale/order_list.twig'), 'utf8');
const script = list.match(/<script\b[^>]*\bid\s*=\s*["']ccp-order-row-actions["'][^>]*>([^]*?)<\/script>/);
assert.ok(script, 'The order list must handle clicking the copy-number control');
assert.match(list, /<a\b[^>]*\bhref\s*=\s*["']{{\s*order\.view\s*}}#tab-history["'][^>]*>\s*{{\s*order\.order_status\s*\|\s*e\s*}}\s*<\/a>/, 'Existing status must lead directly to its order history');

async function click({ clipboard, fallbackResult, isCopyButton = true, phone = null }) {
  const calls = [];
  let clickHandler;
  const button = {
    dataset: phone === null ? { orderNumber: '8241' } : { phoneNumber: phone },
    focus() { calls.push(['focus']); }
  };
  const textarea = {
    value: '',
    style: {},
    setAttribute() {},
    select() { calls.push(['select', this.value]); },
    remove() { calls.push(['remove']); }
  };
  const form = {
    dataset: { copySuccess: 'Copied', copyError: 'Copy failed' },
    addEventListener(event, handler) {
      assert.equal(event, 'click');
      clickHandler = handler;
    }
  };
  const document = {
    getElementById: () => form,
    createElement(tag) {
      assert.equal(tag, 'textarea');
      return textarea;
    },
    body: { appendChild() {} },
    execCommand(command) {
      calls.push([command]);
      if (fallbackResult instanceof Error) throw fallbackResult;
      return fallbackResult;
    }
  };
  const navigator = clipboard && {
    clipboard: {
      async writeText(value) {
        calls.push(['write', value]);
        if (clipboard === 'reject') throw new Error('Permission denied');
      }
    }
  };
  vm.runInNewContext(script[1], {
    document, navigator: navigator || {},
    CodeCartAdmin: { toast: (type, text) => calls.push([type, text]) }
  });
  await clickHandler({ target: { closest: () => isCopyButton ? button : null } });
  return calls;
}

(async () => {
  assert.deepEqual(await click({ clipboard: 'ok' }), [['write', '8241'], ['success', 'Copied']]);
  assert.deepEqual(await click({ clipboard: 'reject', fallbackResult: true }), [
    ['write', '8241'], ['select', '8241'], ['copy'], ['remove'], ['focus'], ['success', 'Copied']
  ]);
  assert.deepEqual(await click({ fallbackResult: false }), [
    ['select', '8241'], ['copy'], ['remove'], ['focus'], ['warning', 'Copy failed']
  ]);
  assert.deepEqual(await click({ fallbackResult: new Error('Legacy copy is blocked') }), [
    ['select', '8241'], ['copy'], ['remove'], ['focus'], ['warning', 'Copy failed']
  ]);
  assert.deepEqual(await click({ clipboard: 'ok', isCopyButton: false }), []);
  assert.match(list, /ccp-order-copy-phone[^>]*data-phone-number=/, 'Phone copy button must expose its exact value');
  assert.deepEqual(await click({ clipboard: 'ok', phone: '+380000000000' }), [['write', '+380000000000'], ['success', 'Copied']]);
  assert.deepEqual(await click({ fallbackResult: true, phone: '+380000000000' }), [
    ['select', '+380000000000'], ['copy'], ['remove'], ['focus'], ['success', 'Copied']
  ]);
  console.log('PASS: copy order number and phone with clipboard, fallback and error feedback');
})().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
