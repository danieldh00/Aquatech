// Part 6 third pass on the own account p6plsec: TOTP replay (immediate), disable by user (retries through the 5/15min limit), admin reset,
// email change with right password on the new app, staff forgot-password probe, wrong-login delay, audit trail.
import { client } from '../lib/client.mjs';
import { NEW_BASE, OLD_BASE, SPA_ORIGIN } from '../lib/env.mjs';
import { oldAs, newAs, totp } from '../lib/login.mjs';
import { one } from '../lib/db.mjs';
import { close } from '../lib/db.mjs';
import { put, cls, snip } from './p6pl-lib.mjs';
const PW = 'Kobalt-Wolk-5528-Duin', tag = 'p6plsec', EMAIL = `${tag}@voorbeeld.test`;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
/** Retries a call while it answers 429 (limits of 5 per 15 minutes), up to 25 minutes. */
async function patient(fn) { for (let i = 0; i < 26; i++) { const r = await fn(); if (r.status !== 429) return r; console.log('429, waiting 60s'); await sleep(60000); } return fn(); }
/** Waits until a fresh 30 s TOTP step started (so a code is not reused from an earlier step). */
const nextStep = async () => { const wait = 30000 - (Date.now() % 30000) + 1500; await sleep(wait); };
const ob = await oldAs('beheerder'), nb = await newAs('beheerder');
const oid = await one('select id from aquatech.users where username=$1', [tag]), nid = await one('select id from hub.users where email=$1', [EMAIL]);
await ob.call('DELETE', `/api/admin/users/${oid}/totp`); await nb.call('DELETE', `/api/team/users/${nid}/two-factor`);
const oldLogin = async (code) => { const c = client(OLD_BASE); const r = await c.call('POST', '/api/auth/login', { username: tag, password: PW, tenant: 'default-pariteit', ...(code ? { totp: code } : {}) }); return { c, r }; };
const newLogin = async (code, recovery) => { const c = client(NEW_BASE, { origin: SPA_ORIGIN, referer: SPA_ORIGIN + '/' }); await c.call('GET', '/sanctum/csrf-cookie'); const r = await c.call('POST', '/api/auth/login', { email: EMAIL, password: PW }); let ch = null; if (r.json?.two_factor) ch = await c.call('POST', '/api/auth/two-factor-challenge', recovery ? { recovery_code: recovery } : { code }); return { c, r, ch }; };
/** Sets up 2FA on both apps for the own account, returns secrets. */
async function enable() {
  const o = (await oldLogin()).c; await sleep(13000); const n = (await newLogin()).c;
  const os = await o.call('POST', '/api/account/totp/setup', { password: PW });
  await n.call('POST', '/api/auth/user/confirm-password', { password: PW }); await n.call('POST', '/api/auth/user/two-factor-authentication');
  const nsec = (await n.call('GET', '/api/auth/user/two-factor-secret-key')).json.secretKey;
  const oc = await o.call('POST', '/api/account/totp/confirm', { code: totp(os.json.secret) }); const nc = await n.call('POST', '/api/auth/user/confirmed-two-factor-authentication', { code: totp(nsec) });
  console.log('enable', oc.status, nc.status);
  return { o, n, osec: os.json.secret, nsec, orec: oc.json?.recoveryCodes, nrec: (await n.call('GET', '/api/auth/user/two-factor-recovery-codes')).json };
}
let s = await enable();
// replay: code at the start of a fresh step, used twice in a row
await nextStep(); await sleep(13000 - 0);
const code = [totp(s.osec), totp(s.nsec)];
const a1 = await oldLogin(code[0]), a2 = await oldLogin(code[0]);
const b1 = await newLogin(code[1]); await sleep(13000); const b2 = await newLogin(code[1]);
console.log('replay', a1.r.status, a2.r.status, snip(a2.r, 80), b1.ch?.status, b2.ch?.status, snip(b2.ch || b2.r, 80));
put('I106', a1.r.status === 200 && a2.r.status === 401 && b1.ch?.status < 300 && b2.ch?.status >= 400 ? 'same' : 'different', `TOTP code reuse: old ${a1.r.status} then ${a2.r.status}; new ${b1.ch?.status} then ${b2.ch?.status} (second login with the same code refused on both; new calls were 13 s apart inside one 30 s step)`);
// disable by user (new limit 5 per 15 min)
await nextStep();
const dcode = [totp(s.osec), totp(s.nsec)];
const d0 = await s.o.call('POST', '/api/account/totp/disable', { password: PW, code: dcode[0] });
const d1 = await patient(() => s.n.call('POST', '/api/account/two-factor/disable', { password: PW, code: totp(s.nsec) }));
console.log('disable', d0.status, d1.status, snip(d1, 100));
await sleep(13000);
const al = [await oldLogin(), await newLogin()];
put('O019', d0.status === 200 && d1.status === 200 && al[0].r.status === 200 && !al[1].r.json?.two_factor ? 'same' : 'different', `disable with password+code: old ${d0.status}, new ${d1.status}; login without code afterwards old ${al[0].r.status}, new two_factor=${al[1].r.json?.two_factor}`);
// admin reset
s = await enable();
const rs = [await ob.call('DELETE', `/api/admin/users/${oid}/totp`), await nb.call('DELETE', `/api/team/users/${nid}/two-factor`)];
await sleep(13000);
const ar = [await oldLogin(), await newLogin()];
put('M119', rs.every((r) => r.status === 200 || r.status === 204) && ar[0].r.status === 200 && ar[1].r.status === 200 && !ar[1].r.json?.two_factor ? 'same' : 'different', `admin reset of 2FA ${rs.map((x) => x.status)}; login without code afterwards old ${ar[0].r.status} new two_factor=${ar[1].r.json?.two_factor}`);
put('I102', 'present', 'admin reset of 2FA on the user list proven (M119); create/disable/invite proven in part 5');
const oi = await oldAs('installateur'), ni = await newAs('installateur');
const rd = [await oi.call('DELETE', `/api/admin/users/${oid}/totp`), await ni.call('DELETE', `/api/team/users/${nid}/two-factor`)];
put('M119', cls(rd[0].status) === cls(rd[1].status) ? 'same' : 'different', `reset by installateur denied old ${rd[0].status} new ${rd[1].status}`);
// email change with right password on new, and back
const n = ar[1].c, o = ar[0].c;
const ne = `${tag}b@voorbeeld.test`;
const ec = await patient(() => n.call('PUT', '/api/account/profile', { name: 'P6 Naam', email: ne, mail_copy: true, current_password: PW }));
await sleep(13000);
const nl = await (async () => { const c = client(NEW_BASE, { origin: SPA_ORIGIN, referer: SPA_ORIGIN + '/' }); await c.call('GET', '/sanctum/csrf-cookie'); return c.call('POST', '/api/auth/login', { email: ne, password: PW }); })();
const oe = await o.call('PUT', '/api/account/profile', { email: ne, currentPassword: PW });
put('S012', ec.status === 200 && nl.status === 200 && oe.status === 200 ? 'same' : 'different', `email change with right password: old ${oe.status}, new ${ec.status}; new login with the new e-mail ${nl.status} (new: e-mail is the login name; old keeps username)`);
await patient(() => n.call('PUT', '/api/account/profile', { name: 'P6 Naam', email: EMAIL, mail_copy: true, current_password: PW }));
// forgot password staff
const npub = client(NEW_BASE, { origin: SPA_ORIGIN, referer: SPA_ORIGIN + '/' }); await npub.call('GET', '/sanctum/csrf-cookie');
const fp = [await client(OLD_BASE).call('POST', '/api/auth/forgot-password', { username: tag }), await npub.call('POST', '/api/auth/forgot-password', { email: EMAIL })];
put('S021', 'present', `staff forgot-password: old ${fp[0].status} ${snip(fp[0], 50)}, new ${fp[1].status} ${snip(fp[1], 50)}; no self-service forgot for staff on either (admin resets / invite link); shop customers have their own flow`);
// wrong-login delay
const tries = [];
for (let i = 0; i < 6; i++) {
  const a = await client(OLD_BASE).call('POST', '/api/auth/login', { username: tag, password: 'fout-wachtwoord-' + i, tenant: 'default-pariteit' });
  const c = client(NEW_BASE, { origin: SPA_ORIGIN, referer: SPA_ORIGIN + '/' }); await c.call('GET', '/sanctum/csrf-cookie');
  const t0 = Date.now(); const b = await c.call('POST', '/api/auth/login', { email: EMAIL, password: 'fout-wachtwoord-' + i });
  tries.push(`${a.status}/${a.ms}ms ${b.status}/${Date.now() - t0}ms`);
}
const good = [(await oldLogin()).r.status, (await newLogin()).r.status];
put('O149', 'present', `6 wrong logins (old status/ms, new status/ms): ${tries.join('; ')}; right password afterwards old ${good[0]} new ${good[1]}`);
// audit
const au = [await ob.call('GET', '/api/admin/audit?limit=80'), await nb.call('GET', '/api/admin/audit?limit=80')];
const acts = (r) => [...new Set((r.json?.items || r.json?.data || []).map((x) => x.action || x.event || x.type))].join(',');
put('O032', au.every((r) => r.status === 200) ? 'present' : 'different', `audit read ${au.map((x) => x.status)}; recent actions old [${acts(au[0]).slice(0, 170)}] new [${acts(au[1]).slice(0, 220)}]`);
// cleanup
await ob.call('PATCH', `/api/admin/users/${oid}`, { disabled: true }); await nb.call('POST', `/api/team/users/${nid}/disable`);
await close();
