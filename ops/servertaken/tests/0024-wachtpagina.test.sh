#!/usr/bin/env bash
# Tests the Cloudflare Worker of the WordPress shop (ops/wpshop/cloudflare/wachtpagina.js) with a fake shop behind it.
# Run: bash ops/servertaken/tests/0024-wachtpagina.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
node --input-type=module - "$HERE/../../wpshop/cloudflare/wachtpagina.js" <<'JS'
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
const { default: worker } = await import(`data:text/javascript,${encodeURIComponent(readFileSync(process.argv[2], 'utf8'))}`);
globalThis.setTimeout = (done) => queueMicrotask(done);
let calls;
// What the shop answers, one status per attempt; the last one stays. 0 = no connection.
async function visit(statuses, { method = 'GET', accept = 'text/html' } = {}) {
  calls = 0;
  globalThis.fetch = async () => {
    const status = statuses[Math.min(calls++, statuses.length - 1)];
    if (!status) throw new TypeError('connection lost');
    return new Response('from the shop', { status });
  };
  const response = await worker.fetch(new Request('https://shop.example/', { method, headers: { Accept: accept } }));
  return { status: response.status, text: await response.text(), headers: response.headers };
}
for (const status of [200, 302, 404, 500, 503]) {
  assert.equal((await visit([status])).text, 'from the shop', `the answer of the shop itself stays (${status})`);
  assert.equal(calls, 1);
}
assert.deepEqual([(await visit([502, 200])).status, calls], [200, 2], 'a short gap is not visible');
for (const status of [0, 502, 504, 520, 521, 522, 523, 524, 525, 526, 530]) {
  const page = await visit([status]);
  assert.equal(page.status, 503, `own page for ${status}`);
  assert.match(page.text, /Even geduld[\s\S]*ververst zichzelf/);
  assert.match(page.text, /http-equiv="refresh"/);
  assert.equal(page.headers.get('cache-control'), 'no-store');
}
await visit([522]);
assert.equal(calls, 1, 'no second long wait');
const order = await visit([502, 200], { method: 'POST' });
assert.deepEqual([order.status, calls], [503, 1], 'an order is never sent twice');
assert.match(order.text, /bevestiging per e-mail/);
assert.doesNotMatch(order.text, /http-equiv="refresh"/);
assert.doesNotMatch((await visit([530], { accept: '*/*' })).text, /</, 'scripts and payment providers get plain text');
console.log('ok - passes everything on, tries a visit again, never an order, and shows our own page when the shop does not answer');
JS
