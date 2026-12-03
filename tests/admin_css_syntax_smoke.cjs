/* Parse shared admin styles before shipping. QA-only; no store dependency. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const postcss = require('postcss');
const root = path.resolve(__dirname, '../upload/admin/view');
const styles = path.join(root, 'stylesheet');
const sources = fs.readdirSync(styles).filter(name =>
  /^(?:bootstrap|stylesheet(?:\.min)?|codecart(?:[-_].*)?)\.css$/i.test(name)
).sort();
assert.ok(sources.includes('stylesheet.css') && sources.includes('stylesheet.min.css'));
assert.ok(sources.includes('codecart-main-ui.css'));

const templates = [
  'common/header', 'catalog/product_list', 'catalog/category_list',
  'catalog/product_form', 'blog/article_list', 'blog/category_list',
  'sale/order_list', 'setting/setting', 'tool/codecart_core', 'marketplace/modification'
];
let parsed = 0;
function inspect(css, from) {
  const tree = postcss.parse(css, {from});
  tree.walkRules(rule => {
    // A previous generated Twig style accidentally used a literal backslash-n
    // between selectors. This parses as an escape but does not match the page.
    assert.ok(!/^\\n(?=[#.\s])/.test(rule.selector.trim()),
      from + ': literal escaped newline in selector ' + rule.selector);
    if (!from.endsWith('codecart-main-ui.css')) return;
    if (!rule.selector.includes('.table') || !/\.btn\b/.test(rule.selector)) return;
    if (!rule.nodes.some(node => node.type === 'decl' &&
        /^(?:min-|max-)?width$/.test(node.prop) && node.important &&
        /^\d+(?:\.\d+)?px$/.test(node.value))) return;
    for (const selector of rule.selectors) {
      assert.ok(selector.includes('.ccp-icon-action'),
        from + ': fixed-width table button without explicit icon-only class: ' + selector);
    }
  });
  tree.walkDecls(/^(?:-webkit-)?box-shadow$/, decl => {
    assert.ok(!/\\(?:\t|9(?:\s|$))/.test(decl.value),
      from + ': obsolete escaped-tab shadow declaration');
  });
  parsed++;
}
for (const name of sources) {
  const file = path.join(styles, name);
  inspect(fs.readFileSync(file, 'utf8'), file);
}
for (const name of templates) {
  const file = path.join(root, 'template', name + '.twig');
  const source = fs.readFileSync(file, 'utf8');
  const open = (source.match(/<style\b/gi) || []).length;
  const close = (source.match(/<\/style\s*>/gi) || []).length;
  assert.equal(open, close, file + ': unmatched style tag');
  for (const match of source.matchAll(/<style\b[^>]*>([\s\S]*?)<\/style\s*>/gi)) {
    const css = match[1].replace(/\{\{[\s\S]*?\}\}/g, 'var(--twig-value)')
      .replace(/\{%[\s\S]*?%\}/g, '').replace(/\{#[\s\S]*?#\}/g, '');
    inspect(css, file);
  }
}
assert.throws(() => postcss.parse('.test { color: "red; }'));
assert.throws(() => postcss.parse('.test { color: red;'));
assert.throws(() => postcss.parse('.test { color: red background: blue; }'));
assert.throws(() => inspect('.ok {color: red;}\\n#bad {color: blue;}', 'fixture.css'));
assert.throws(() => inspect('#content .table .btn {width:35px!important}', 'codecart-main-ui.css'));
console.log('PASS admin CSS syntax and scoped table buttons: ' + parsed + ' CSS sources/blocks');
