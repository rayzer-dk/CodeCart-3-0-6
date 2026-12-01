import http from 'k6/http';
import { check, sleep } from 'k6';

const base = (__ENV.BASE_URL || '').replace(/\/+$/, '');
const category = Number(__ENV.CATEGORY_ID);
const product = Number(__ENV.PRODUCT_ID);
const term = __ENV.SEARCH_TERM || '';
const marker = __ENV.EXPECT_PRODUCT || '';
const forum = __ENV.FORUM_PATH || '';
if (__ENV.CONFIRM_STAGING !== 'YES' || !/^https?:\/\/[^/@?#]+(?:\/[^?#]*)?$/.test(base)) {
  throw new Error('Use an authorized isolated staging URL and CONFIRM_STAGING=YES.');
}
if (!Number.isSafeInteger(category) || category < 1 || !Number.isSafeInteger(product) || product < 1 || !term || !marker) {
  throw new Error('CATEGORY_ID, PRODUCT_ID, SEARCH_TERM and EXPECT_PRODUCT must describe an existing fixture.');
}
if (forum && (!forum.startsWith('/') || forum.startsWith('//') || forum.includes('\\') || forum.includes('#'))) {
  throw new Error('FORUM_PATH must be a same-site relative path.');
}
const vus = Number(__ENV.VUS || 2);
const seconds = Number(__ENV.DURATION_SECONDS || 60);
if (!Number.isSafeInteger(vus) || vus < 1 || vus > 50 || !Number.isSafeInteger(seconds) || seconds < 10 || seconds > 600) {
  throw new Error('VUS 1–50; DURATION_SECONDS 10–600.');
}
const p95 = Number(__ENV.P95_MS || 1500);
if (!Number.isFinite(p95) || p95 <= 0) throw new Error('Invalid P95_MS');
export const options = {
  vus,
  duration: seconds + 's',
  maxRedirects: 0,
  thresholds: {
    http_req_failed: ['rate<0.01'],
    checks: ['rate>0.99'],
    'http_req_duration{page:category}': ['p(95)<' + p95],
    'http_req_duration{page:product}': ['p(95)<' + p95],
    'http_req_duration{page:search}': ['p(95)<' + p95],
    'http_req_duration{page:cart}': ['p(95)<' + p95],
    ...(forum ? {'http_req_duration{page:forum}': ['p(95)<' + p95]} : {}),
  },
};
function visit(path, page, expected) {
  const res = http.get(base + path, { tags: { page, name: page }, timeout: '15s' });
  check(res, {
    [page + ': HTTP 200']: r => r.status === 200,
    [page + ': no PHP error']: r => typeof r.body === 'string' && !/Fatal error:|Uncaught (?:Error|Exception):|SQLSTATE\[/.test(r.body),
    [page + ': expected content']: r => !expected || (typeof r.body === 'string' && r.body.includes(expected)),
  });
}
export default function () {
  visit('/index.php?route=product/category&path=' + category, 'category', null);
  visit('/index.php?route=product/product&product_id=' + product, 'product', marker);
  visit('/index.php?route=product/search&search=' + encodeURIComponent(term), 'search', null);
  // Read-only cart view. No orders, payments, emails, registration or inventory mutation.
  visit('/index.php?route=checkout/cart', 'cart', null);
  if (forum) visit(forum, 'forum', null);
  sleep(1);
}
