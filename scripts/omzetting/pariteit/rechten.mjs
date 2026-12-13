#!/usr/bin/env node
// Golden outcomes of "who may call which route" in the old app, for the parity test of the new stack: every signed-in
// API route that exists in both apps (same method and path; `:id` and `{id}` count as the same) is called in the old app
// by one account per default role (beheerder, installateur, planner, picker, klant). Per role the outcome is
//   denied  = 401 or 403 (the role may not),
//   unknown = 404 (the old route looks the record up before it checks the right, so it says nothing),
//   allowed = anything else (2xx, 400/422 on the empty body, 409 for a module that is off, ...).
// The new stack's route list comes from `php artisan route:list --json` (needs backend/vendor and PHP 8.5).
// tests/Feature/Pariteit/RechtenPerRolTest.php calls the same routes in the new stack and compares where both sides
// are decisive. Old routes are found in hub/backend/src by their literal path.
// Output: backend/tests/Fixtures/Pariteit/rechten.json (committed). Regenerate after a route or rights change:
//   TEST_DATABASE_URL=postgres://… node --import ./hub/backend/test/helpers/fast-scrypt.js scripts/omzetting/pariteit/rechten.mjs
// Check mode: add --check (fails when the committed file is stale). Needs the hub/backend dependencies.
import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
import { readFileSync, readdirSync, statSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const require = createRequire(import.meta.url);
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const hub = path.join(root, 'hub/backend');
const { createApp } = require(path.join(hub, 'src/server'));
const { openDb } = require(path.join(hub, 'src/database/db'));
const { createStore } = require(path.join(hub, 'src/platform/store'));
const { createLogin, listen } = require(path.join(hub, 'test/helpers/http-client'));

const OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/rechten.json');
const ROLES = ['beheerder', 'installateur', 'planner', 'picker', 'klant'];
const PASSWORD = 'Tuin-Plan-2026!';
/** A uuid no record has, for the path parameters. */
const MISSING = '00000000-0000-4000-8000-0000000000aa';
/** Routes that change the session or the account itself: calling them would end or alter the login of the role. */
const SKIP = new Set(['POST api/auth/logout', 'POST api/auth/login', 'POST api/account/password', 'DELETE api/account/sessions', 'POST api/environment']);

/**
 * A path in a comparable form: no leading slash, every parameter as {}.
 * @param {string} routePath The path (`/api/x/:id` or `api/x/{id}`).
 * @returns {string} The normalized path.
 */
const normalize = (routePath) => routePath.replace(/^\/+/, '').replace(/\{[^}]+\}|:[A-Za-z_]+\??/g, '{}');

/**
 * All .js files below a folder.
 * @param {string} folder The folder.
 * @returns {string[]} The file paths.
 */
const jsFiles = (folder) => readdirSync(folder).flatMap((name) => {
  const full = path.join(folder, name);
  return statSync(full).isDirectory() ? jsFiles(full) : name.endsWith('.js') ? [full] : [];
});

const oldRoutes = new Map();
for (const file of jsFiles(path.join(hub, 'src'))) {
  for (const match of readFileSync(file, 'utf8').matchAll(/\.(get|post|put|patch|delete)\(\s*['`](\/api\/[^'`$]+)['`]/g)) {
    oldRoutes.set(`${match[1].toUpperCase()} ${normalize(match[2])}`, match[2]);
  }
}

const listed = JSON.parse(execFileSync('php', ['artisan', 'route:list', '--json', '--path=api'], { cwd: path.join(root, 'backend'), encoding: 'utf8', maxBuffer: 1 << 26 }));
const routes = [];
for (const route of listed) {
  if (!route.middleware.some((name) => name.includes('Authenticate:sanctum'))) continue;
  for (const method of route.method.split('|')) {
    if (method === 'HEAD') continue;
    const key = `${method} ${normalize(route.uri)}`;
    if (SKIP.has(key) || !oldRoutes.has(key)) continue;
    routes.push({ method, uri: route.uri, old: oldRoutes.get(key) });
  }
}
routes.sort((left, right) => `${left.uri} ${left.method}`.localeCompare(`${right.uri} ${right.method}`));

const db = openDb();
const store = createStore(db);
const main = store.ensureTenant().id;
for (const role of ROLES) {
  const made = await store.createAccount(main, { username: `rol-${role}`, displayName: role, role, password: PASSWORD });
  if (made.error) throw new Error(`account ${role}: ${made.error}`);
}
const app = createApp({ env: { ADMIN_TOTP_REQUIRED: '0', AUTO_WORK_ORDER: '0', CAPTCHA_DISABLED: '1' }, secret: 's'.repeat(64), db, loginDelayMs: 0 });
const { server, base } = await listen(app);
const as = createLogin(base, { password: PASSWORD, extraBody: { mustChangePassword: false } });
const clients = Object.fromEntries(await Promise.all(ROLES.map(async (role) => [role, await as(`rol-${role}`)])));

/**
 * The outcome of one call in the old app.
 * @param {number} status The HTTP status.
 * @returns {'allowed'|'denied'|'unknown'} The outcome.
 */
const outcomeOf = (status) => (status === 401 || status === 403 ? 'denied' : status === 404 ? 'unknown' : 'allowed');

const cases = [];
try {
  for (const route of routes) {
    const url = `/app${route.old.replace(/:[A-Za-z_]+\??/g, MISSING)}`;
    const outcome = {};
    for (const role of ROLES) {
      const client = clients[role];
      const answer = route.method === 'GET' ? await client.get(url)
        : route.method === 'DELETE' ? await client.del(url, {})
          : await client[route.method.toLowerCase()](url, {});
      outcome[role] = outcomeOf(answer.status);
    }
    cases.push({ method: route.method, uri: route.uri, outcome });
  }
} finally {
  server.close();
}

const json = `{"param": "${MISSING}", "cases": [\n${cases.map((entry) => JSON.stringify(entry)).join(',\n')}\n]}\n`;
if (process.argv.includes('--check')) {
  if (readFileSync(OUTPUT, 'utf8') !== json) {
    console.error('rechten.json is stale: run node scripts/omzetting/pariteit/rechten.mjs');
    process.exit(1);
  }
} else {
  writeFileSync(OUTPUT, json);
  console.log(`${cases.length} routes x ${ROLES.length} roles -> ${path.relative(root, OUTPUT)}`);
}
process.exit(0);
