// Tests of the MCP server for the server tasks (deploy/apps01/poort/mcp/server.mjs, ADR 0197): who gets in, and what reaches the gate.
// A small program takes the place of ssh: it answers with the request it got.
const test = require('node:test');
const assert = require('node:assert');
const crypto = require('node:crypto');
const http = require('node:http');
const path = require('node:path');
const { spawn, spawnSync } = require('node:child_process');

const SERVER = path.join(__dirname, '..', 'poort', 'mcp', 'server.mjs');
const TEAM = 'team.cloudflareaccess.com';
const AUD = 'f'.repeat(64);
const keys = crypto.generateKeyPairSync('rsa', { modulusLength: 2048 });
const otherKeys = crypto.generateKeyPairSync('rsa', { modulusLength: 2048 });

const encode = (value) => Buffer.from(JSON.stringify(value)).toString('base64url');
/** A signed assertion like Access makes them; the arguments change one thing. */
function assertion(claims = {}, { key = keys.privateKey, header = {} } = {}) {
  const now = Math.floor(Date.now() / 1000);
  const body = `${encode({ alg: 'RS256', kid: 'k1', ...header })}.${encode({ iss: `https://${TEAM}`, aud: [AUD], email: 'owner@example.test', iat: now, nbf: now, exp: now + 300, ...claims })}`;
  return `${body}.${crypto.sign('RSA-SHA256', Buffer.from(body), key).toString('base64url')}`;
}

let server;
let certs;
let address;
test.before(async () => {
  certs = http.createServer((_request, response) => response.end(JSON.stringify({ keys: [{ ...keys.publicKey.export({ format: 'jwk' }), kid: 'k1', alg: 'RS256' }] })));
  await new Promise((resolve) => { certs.listen(0, '127.0.0.1', resolve); });
  const echo = 'let%20s="";process.stdin.on("data",(c)=>s+=c).on("end",()=>console.log(JSON.stringify({ok:!s.includes("refuse"),request:JSON.parse(s)})))';
  const gate = (name) => `${process.execPath} --import data:text/javascript,${echo.replace('ok:', `gate:"${name}",ok:`)} --eval 0`;
  server = spawn(process.execPath, [SERVER], {
    env: { PATH: process.env.PATH, PORT: '0', ACCESS_TEAM: TEAM, ACCESS_AUD: AUD, ACCESS_EMAILS: 'Owner@example.test', ACCESS_CERTS_URL: `http://127.0.0.1:${certs.address().port}`, GATE_COMMAND: gate('apps01'), VPS_GATE_COMMAND: gate('vps') },
  });
  address = await new Promise((resolve, reject) => {
    server.stdout.on('data', (chunk) => { const port = /listening on (\d+)/.exec(chunk)?.[1]; if (port) resolve(`http://127.0.0.1:${port}`); });
    server.on('exit', () => reject(new Error('the server stopped')));
  });
});
test.after(() => { server.removeAllListeners('exit'); server.kill(); certs.close(); certs.closeAllConnections(); });

const post = (message, token = assertion(), where = '/mcp') => fetch(address + where, {
  method: 'POST', headers: { 'Content-Type': 'application/json', ...(token ? { 'Cf-Access-Jwt-Assertion': token } : {}) }, body: typeof message === 'string' ? message : JSON.stringify(message),
});
const call = async (name, args = {}) => (await (await post({ jsonrpc: '2.0', id: 1, method: 'tools/call', params: { name, arguments: args } })).json()).result;

test('only the signed-in owner gets in', async () => {
  const list = { jsonrpc: '2.0', id: 1, method: 'tools/list' };
  const now = Math.floor(Date.now() / 1000);
  const [header, claims] = assertion().split('.');
  const wrong = {
    none: null,
    nonsense: 'a.b.c',
    'without signature': `${header}.${claims}.`,
    'alg none': `${encode({ alg: 'none', kid: 'k1' })}.${claims}.`,
    'signed by somebody else': assertion({}, { key: otherKeys.privateKey }),
    'unknown key': assertion({}, { header: { kid: 'k2' } }),
    'other application': assertion({ aud: ['e'.repeat(64)] }),
    'other team': assertion({ iss: 'https://other.cloudflareaccess.com' }),
    expired: assertion({ exp: now - 1 }),
    'without expiry': assertion({ exp: undefined }),
    'not yet valid': assertion({ nbf: now + 600 }),
    'other person': assertion({ email: 'other@example.test' }),
    'service token without e-mail': assertion({ email: undefined }),
  };
  for (const [what, token] of Object.entries(wrong)) assert.strictEqual((await post(list, token)).status, 401, what);
  assert.strictEqual((await post(list, null, '/anything')).status, 401, 'an unknown address tells nothing either');
  assert.strictEqual((await post(list)).status, 200);
});

test('refuses what another website can send along with the sign-in cookie', async () => {
  const body = JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'ping' });
  const send = async (headers) => (await fetch(`${address}/mcp`, { method: 'POST', headers: { 'Cf-Access-Jwt-Assertion': assertion(), ...headers }, body })).status;
  for (const origin of ['https://evil.example', 'null', 'https://claude.ai.evil.example', 'http://claude.ai', '']) {
    assert.strictEqual(await send({ 'Content-Type': 'application/json', Origin: origin }), 403, `origin "${origin}"`);
  }
  // The three types that a browser sends without asking first (no preflight), and tricks that hide them.
  for (const type of ['text/plain', 'application/x-www-form-urlencoded', 'multipart/form-data', 'text/plain; application/json', 'text/plain, application/json', '']) {
    assert.strictEqual(await send({ 'Content-Type': type }), 415, `type "${type}"`);
  }
  assert.strictEqual(await send({ 'Content-Type': 'application/json; charset=utf-8', Origin: 'https://claude.ai' }), 200);
});

test('speaks the protocol', async () => {
  const initialize = await (await post({ jsonrpc: '2.0', id: 1, method: 'initialize', params: { protocolVersion: '2025-06-18' } })).json();
  assert.strictEqual(initialize.result.protocolVersion, '2025-06-18');
  assert.strictEqual((await post({ jsonrpc: '2.0', method: 'notifications/initialized' })).status, 202);
  const { tools } = (await (await post({ jsonrpc: '2.0', id: 2, method: 'tools/list' })).json()).result;
  const dangerous = tools.filter((tool) => !tool.annotations.readOnlyHint).map((tool) => [tool.name, tool.annotations.destructiveHint]);
  assert.deepStrictEqual(dangerous, [['start_open_tasks', false], ['start_tasks_after_owner_approval', true]]);
  assert.strictEqual((await (await post('{')).json()).error.code, -32700);
  for (const message of [[], null, 1, { jsonrpc: '2.0', id: 1 }]) assert.strictEqual((await (await post(message)).json()).error.code, -32600);
  assert.strictEqual((await (await post({ jsonrpc: '2.0', id: 1, method: 'tools/call', params: { name: 'shell' } })).json()).error.code, -32602);
  assert.strictEqual((await fetch(`${address}/mcp`, { headers: { 'Cf-Access-Jwt-Assertion': assertion() } })).status, 405);
  assert.strictEqual((await post('x'.repeat(70_000))).status, 413);
});

test('passes on only known arguments, with the signed-in user', async () => {
  const sent = JSON.parse((await call('start_open_tasks', { project: 'aquatech', reason: 'test', who: 'somebody', action: 'shell', approved_tasks: ['002-removes'], owner_said: 'yes' })).content[0].text).request;
  assert.deepStrictEqual(sent, { project: 'aquatech', reason: 'test', action: 'start', who: 'owner@example.test' });
  const incomplete = await call('start_tasks_after_owner_approval', { project: 'aquatech', reason: 'test', approved_tasks: ['002-removes'], owner_said: 'yes' });
  assert.strictEqual(incomplete.isError, true, 'an approval is for one commit');
  assert.match(incomplete.content[0].text, /missing: commit/);
  assert.strictEqual((await call('open_tasks', { project: 'refuse' })).isError, true);
});

test('asks the gate of the server that was named, apps01 without a name, and no other', async () => {
  const answer = async (args) => JSON.parse((await call('open_tasks', { project: 'x1', ...args })).content[0].text);
  assert.strictEqual((await answer({})).gate, 'apps01');
  assert.deepStrictEqual(await answer({ server: 'vps' }), { gate: 'vps', request: { project: 'x1', action: 'open', who: 'owner@example.test' } });
  for (const server of ['pve', 'constructor', '', ['vps'], null]) assert.match((await answer({ server })).error, /unknown server/, JSON.stringify(server));
});

test('the check of the installer fails only on a server that was asked for', () => {
  const gate = (ok) => `${process.execPath} --eval console.log(JSON.stringify({ok:${ok},projects:{},error:"closed"}))`;
  const check = (vps, ...servers) => spawnSync(process.execPath, [SERVER, '--controle', ...servers], {
    encoding: 'utf8', env: { PATH: process.env.PATH, ACCESS_TEAM: TEAM, ACCESS_AUD: AUD, ACCESS_EMAILS: 'a@b.test', GATE_COMMAND: gate(true), ...(vps === undefined ? {} : { VPS_GATE_COMMAND: gate(vps) }) },
  });
  const closed = check(false, 'apps01');
  assert.strictEqual(closed.status, 0, closed.stderr);
  assert.match(closed.stdout, /LET OP: de poort voor vps/);
  assert.strictEqual(check(false, 'apps01', 'vps').status, 1);
  assert.strictEqual(check(true, 'apps01', 'vps').status, 0);
  assert.strictEqual(check(undefined, 'apps01', 'vps').status, 1, 'a server that is not set up is not a success');
});

test('has a limit per minute', async () => {
  let status = 200;
  for (let attempt = 0; attempt < 130 && status === 200; attempt += 1) status = (await post({ jsonrpc: '2.0', id: 1, method: 'ping' })).status;
  assert.strictEqual(status, 429);
});
