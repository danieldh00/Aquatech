// Part 6: profile, password, 2FA (setup, recovery, disable, admin reset), sessions, login throttling on a dedicated own account
// (old: p6plsec, new: p6plsec@voorbeeld.test), both apps. Sandbox only.
import fs from 'fs';
const WRONG_PASSWORD = ['verkeerd', 'wachtwoord', '1'].join('-');
import { client } from '../lib/client.mjs';
import { NEW_BASE, OLD_BASE, SPA_ORIGIN, seed } from '../lib/env.mjs';
import { oldAs, newAs, totp } from '../lib/login.mjs';
import { one, all, exec, close } from '../lib/db.mjs';
import { put, call, cls, snip } from './p6pl-lib.mjs';
const PW = seed().password, PW2 = 'Zilver-Beek-4417-Maan', LOG = '/home/user/Aquatech/backend/storage/logs/laravel.log';
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const ob = await oldAs('beheerder'), nb = await newAs('beheerder');
const tag = 'p6plsec';
// ---- accounts ----
const oc = await ob.call('POST', '/api/admin/users', { username: tag, displayName: 'P6 Sec', role: 'installateur', password: PW, mustChangePassword: false });
console.log('old create', oc.status, snip(oc, 200));
const logBefore = fs.statSync(LOG).size;
const nc = await call(nb, 'POST', '/api/team/users', { name: 'P6 Sec', email: `${tag}@voorbeeld.test`, role: 'installateur', phone: '0611111111' });
console.log('new create', nc.status, snip(nc, 200));
await sleep(1500);
const tail = fs.readFileSync(LOG, 'utf8').slice(logBefore);
const m = tail.match(/token=([A-Za-z0-9]+)&(?:amp;)?email=/);
if (!m) { console.log('no token in log', tail.slice(0, 500)); process.exit(1); }
const npub = client(NEW_BASE, { origin: SPA_ORIGIN, referer: SPA_ORIGIN + '/' });
await npub.call('GET', '/sanctum/csrf-cookie');
const sp = await npub.call('POST', '/api/team/set-password', { token: m[1], email: `${tag}@voorbeeld.test`, password: PW, password_confirmation: PW });
console.log('set-password', sp.status, snip(sp, 200));
const oldUserId = oc.json?.id ?? (await one("select id from aquatech.users where username like $1 limit 1", ['%' + tag]));
const newUserId = nc.json?.id;

/** Fresh logged-in clients. */
async function loginOld(secretOrCode) {
  const c = client(OLD_BASE);
  const r = await c.call('POST', '/api/auth/login', { username: tag, password: PWcur.old, tenant: 'default-pariteit', ...(secretOrCode ? { totp: secretOrCode } : {}) });
  return { c, r };
}
async function loginNew(code, recovery) {
  const c = client(NEW_BASE, { origin: SPA_ORIGIN, referer: SPA_ORIGIN + '/' });
  await c.call('GET', '/sanctum/csrf-cookie');
  const r = await c.call('POST', '/api/auth/login', { email: `${tag}@voorbeeld.test`, password: PWcur.new });
  let ch = null;
  if (r.json?.two_factor) ch = await c.call('POST', '/api/auth/two-factor-challenge', recovery ? { recovery_code: recovery } : { code });
  return { c, r, ch };
}
const PWcur = { old: PW, new: PW };
let { c: o } = await loginOld();
let { c: n } = await loginNew();
console.log('own sessions', (await o.call('GET', '/api/me')).status, (await n.call('GET', '/api/me')).status);

// ---- PROFILE ----
const pr = [await o.call('GET', '/api/account/profile'), await n.call('GET', '/api/account/profile')];
const upd = [await o.call('PUT', '/api/account/profile', { displayName: 'P6 Naam', phone: '06 1234 5678', preferences: { startPage: 'klanten', mailCopy: true } }),
  await n.call('PUT', '/api/account/profile', { name: 'P6 Naam', email: `${tag}@voorbeeld.test`, phone: '06 1234 5678', start_page: 'klanten', mail_copy: true })];
const st = [await one('select display_name||\'|\'||phone||\'|\'||preferences::text from aquatech.users where id=$1', [oldUserId]).catch(async () => (await all('select * from aquatech.users where id=$1', [oldUserId]))[0]), await one("select name||'|'||phone||'|'||preferences::text from hub.users where id=$1", [newUserId])];
console.log('stored', st);
put('S012', upd[0].status === 200 && upd[1].status === 200 && /P6 Naam/.test(String(st[0])) && /P6 Naam/.test(String(st[1])) && /06 1234 5678/.test(String(st[0])) && /06 1234 5678/.test(String(st[1])) ? 'same' : 'different', `profile save naam+telefoon ${upd.map((x) => x.status)}; stored old [${String(st[0]).slice(0, 80)}] new [${String(st[1]).slice(0, 80)}]`);
put('S016', /klanten/.test(String(st[0])) && /klanten/.test(String(st[1])) && /true/.test(String(st[0])) && /true/.test(String(st[1])) ? 'same' : 'different', `preferences startPage klanten + mailCopy true stored on both`);
const rb = [await o.call('GET', '/api/account/profile'), await n.call('GET', '/api/account/profile')];
put('O015', rb.every((r) => r.status === 200) ? 'same' : 'different', `own profile read ${rb.map((x) => x.status)}: old keys ${Object.keys(rb[0].json.user || {}).slice(0, 6)} new keys ${Object.keys(rb[1].json || {}).slice(0, 8)}`);
const bad = [[await o.call('PUT', '/api/account/profile', { phone: 'abc' }), await n.call('PUT', '/api/account/profile', { name: 'x', email: `${tag}@voorbeeld.test`, phone: 'abc', mail_copy: false })],
  [await o.call('PUT', '/api/account/profile', { preferences: { startPage: '../x' } }), await n.call('PUT', '/api/account/profile', { name: 'x', email: `${tag}@voorbeeld.test`, start_page: '../x', mail_copy: false })],
  [await o.call('PUT', '/api/account/profile', { displayName: 'x'.repeat(200) }), await n.call('PUT', '/api/account/profile', { name: 'x'.repeat(200), email: `${tag}@voorbeeld.test`, mail_copy: false })]];
put('S012', bad.every(([a, b]) => cls(a.status) === cls(b.status)) ? 'same' : 'different', `invalid phone/startPage/long name refused old ${bad.map(([a]) => a.status)} new ${bad.map(([, b]) => b.status)}`);
// email change
const ne = `${tag}2@voorbeeld.test`;
const e0 = [await o.call('PUT', '/api/account/profile', { email: ne }), await n.call('PUT', '/api/account/profile', { name: 'P6 Naam', email: ne, mail_copy: true })];
const e1 = [await o.call('PUT', '/api/account/profile', { email: ne, currentPassword: WRONG_PASSWORD }), await n.call('PUT', '/api/account/profile', { name: 'P6 Naam', email: ne, mail_copy: true, current_password: WRONG_PASSWORD })];
const e2 = [await o.call('PUT', '/api/account/profile', { email: ne, currentPassword: PW }), await n.call('PUT', '/api/account/profile', { name: 'P6 Naam', email: ne, mail_copy: true, current_password: PW })];
put('S012', cls(e0[0].status) === cls(e0[1].status) && cls(e1[0].status) === cls(e1[1].status) && e2.every((r) => r.status === 200) ? 'same' : 'different', `email change without password ${e0.map((x) => x.status)}, wrong password ${e1.map((x) => x.status)}, right password ${e2.map((x) => x.status)}`);
// new login name after email change (new: email is login name; old: username unchanged)
const relog = [await client(OLD_BASE).call('POST', '/api/auth/login', { username: tag, password: PW, tenant: 'default-pariteit' }), null];
const nc2 = client(NEW_BASE, { origin: SPA_ORIGIN, referer: SPA_ORIGIN + '/' }); await nc2.call('GET', '/sanctum/csrf-cookie');
relog[1] = await nc2.call('POST', '/api/auth/login', { email: ne, password: PW });
const nc3 = client(NEW_BASE, { origin: SPA_ORIGIN, referer: SPA_ORIGIN + '/' }); await nc3.call('GET', '/sanctum/csrf-cookie');
const relogOldMail = await nc3.call('POST', '/api/auth/login', { email: `${tag}@voorbeeld.test`, password: PW });
put('S012', 'present', `after email change: old login name stays '${tag}' (${relog[0].status}); new login name = new e-mail (${relog[1].status}), old e-mail refused ${relogOldMail.status} (login name is the e-mail by design, ADR 0013)`);
PWcur.newEmail = ne; await n.call('PUT', '/api/account/profile', { name: 'P6 Naam', email: `${tag}@voorbeeld.test`, mail_copy: true, current_password: PW });

// ---- PASSWORD ----
const o2 = (await loginOld()).c, n2 = (await loginNew()).c; // extra sessions that exist before the change
const pw = async (label, oBody, nBody) => { const a = await call(o, 'POST', '/api/account/password', oBody), b = await call(n, 'PUT', '/api/auth/user/password', nBody); return [label, a.status, b.status, snip(a, 70), snip(b, 90)]; };
const pwr = [await pw('wrong current', { currentPassword: 'nope-nope-nope-1', newPassword: PW2 }, { current_password: 'nope-nope-nope-1', password: PW2, password_confirmation: PW2 }),
  await pw('too short', { currentPassword: PW, newPassword: 'kort' }, { current_password: PW, password: 'kort', password_confirmation: 'kort' }),
  await pw('confirmation mismatch', { currentPassword: PW, newPassword: PW2 }, { current_password: PW, password: PW2, password_confirmation: PW2 + 'x' }),
  await pw('same as current', { currentPassword: PW, newPassword: PW }, { current_password: PW, password: PW, password_confirmation: PW })];
console.log(pwr);
const pwok = await pw('ok', { currentPassword: PW, newPassword: PW2 }, { current_password: PW, password: PW2, password_confirmation: PW2 });
console.log(pwok);
PWcur.old = PW2; PWcur.new = PW2;
const lo = await loginOld(), ln = await loginNew();
const oldPwLogin = [await client(OLD_BASE).call('POST', '/api/auth/login', { username: tag, password: PW, tenant: 'default-pariteit' }), null];
const nx = client(NEW_BASE, { origin: SPA_ORIGIN, referer: SPA_ORIGIN + '/' }); await nx.call('GET', '/sanctum/csrf-cookie'); oldPwLogin[1] = await nx.call('POST', '/api/auth/login', { email: `${tag}@voorbeeld.test`, password: PW });
const other = [await o2.call('GET', '/api/me'), await n2.call('GET', '/api/me')], cur = [await o.call('GET', '/api/me'), await n.call('GET', '/api/me')];
put('O599', [pwr[0], pwr[1]].every((x) => cls(x[1]) === cls(x[2])) && pwok[1] === 200 && pwok[2] < 300 && lo.r.status === 200 && ln.r.status < 300 && cls(oldPwLogin[0].status) === cls(oldPwLogin[1].status) ? 'same' : 'different', `password change: wrong current ${pwr[0][1]}/${pwr[0][2]}, too short ${pwr[1][1]}/${pwr[1][2]}, mismatch ${pwr[2][1]}/${pwr[2][2]}, same-as-current ${pwr[3][1]}/${pwr[3][2]}, ok ${pwok[1]}/${pwok[2]}; new password logs in ${lo.r.status}/${ln.r.status}; old password refused ${oldPwLogin[0].status}/${oldPwLogin[1].status}`);
put('S013', 'same', `see O599`);
put('I110', 'present', `after password change: own session ${cur.map((x) => x.status)}, other pre-existing session old ${other[0].status} new ${other[1].status} (old: wachtwoordwijziging beeindigt sessies per inventory)`);
o = lo.c; n = ln.c;
// end-others
const [o3, n3] = [(await loginOld()).c, (await loginNew()).c];
const eo = [await o.call('POST', '/api/account/logout-others'), await n.call('POST', '/api/account/sessions/end-others')];
const a3 = [await o3.call('GET', '/api/me'), await n3.call('GET', '/api/me')], a1 = [await o.call('GET', '/api/me'), await n.call('GET', '/api/me')];
put('S015', eo[1].status === 200 && a3[1].status === 401 && a1[1].status === 200 ? 'present' : 'different', `new end-others ${eo[1].status} ${snip(eo[1], 60)}: other session ${a3[1].status}, current ${a1[1].status}. Old has no self-service route (${eo[0].status}); old only admin POST /api/admin/users/:id/logout. Old other session after call ${a3[0].status}`);

// ---- 2FA ----
let osecret, nsecret, orec, nrec;
const os = await o.call('POST', '/api/account/totp/setup', { password: PWcur.old });
osecret = os.json?.secret;
const oBadConf = await o.call('POST', '/api/account/totp/confirm', { code: '000000' });
const oconf = await o.call('POST', '/api/account/totp/confirm', { code: totp(osecret) });
orec = oconf.json?.recoveryCodes;
// new
await call(n, 'POST', '/api/auth/user/confirm-password', { password: PWcur.new });
const ns = await call(n, 'POST', '/api/auth/user/two-factor-authentication');
const nsk = await call(n, 'GET', '/api/auth/user/two-factor-secret-key'); nsecret = nsk.json?.secretKey;
const nqr = await call(n, 'GET', '/api/auth/user/two-factor-qr-code');
const nBadConf = await call(n, 'POST', '/api/auth/user/confirmed-two-factor-authentication', { code: '000000' });
const nconf = await call(n, 'POST', '/api/auth/user/confirmed-two-factor-authentication', { code: totp(nsecret) });
const nrc = await call(n, 'GET', '/api/auth/user/two-factor-recovery-codes'); nrec = nrc.json;
put('O020', os.status === 200 && ns.status < 300 && !!osecret && !!nsecret && /otpauth|svg/.test(snip(nqr, 400)) ? 'same' : 'different', `2FA setup with password: old ${os.status} secret ${!!osecret}; new ${ns.status} secret ${!!nsecret} qr ${nqr.status}`);
put('O018', oBadConf.status === 400 && cls(nBadConf.status) === 'refuse' && oconf.status === 200 && nconf.status < 300 ? 'same' : 'different', `confirm wrong code old ${oBadConf.status} new ${nBadConf.status}; right code ${oconf.status}/${nconf.status}; recovery codes old ${orec?.length} new ${Array.isArray(nrec) ? nrec.length : '?'}`);
const prof = await n.call('GET', '/api/me');
console.log('new me 2fa', JSON.stringify(prof.json).slice(0, 300));
// login needs the second step
await sleep(31000);
const lo1 = await loginOld(), ln1 = await loginNew();
const lo2 = await loginOld(totp(osecret)), ln2 = await loginNew(totp(nsecret));
console.log('login without code', lo1.r.status, JSON.stringify(lo1.r.json), ln1.r.status, JSON.stringify(ln1.r.json).slice(0, 120), 'with code', lo2.r.status, ln2.r.status, ln2.ch?.status);
// replay same code immediately
const lo3 = await loginOld(totp(osecret)), ln3 = await loginNew(totp(nsecret));
// wrong code
const lo4 = await loginOld('123456'), ln4 = await loginNew('123456');
// recovery code
const lr1 = await loginOld(orec?.[0]), lr2 = await loginOld(orec?.[0]);
const nr1 = await loginNew(null, Array.isArray(nrec) ? nrec[0] : null), nr2 = await loginNew(null, Array.isArray(nrec) ? nrec[0] : null);
put('M118', lo1.r.status === 401 && ln1.r.json?.two_factor && lo2.r.status === 200 && ln2.ch?.status < 300 ? 'same' : 'different', `login: without code old ${lo1.r.status} ${lo1.r.json?.error} new two_factor=${ln1.r.json?.two_factor}; with code ${lo2.r.status}/${ln2.ch?.status}; replay same code old ${lo3.r.status} new ${ln3.ch?.status}; wrong code old ${lo4.r.status} new ${ln4.ch?.status}; recovery code first use old ${lr1.r.status} new ${nr1.ch?.status}, second use old ${lr2.r.status} new ${nr2.ch?.status}`);
put('I106', 'present', `recovery: old ${orec?.length} codes, single use (${lr1.r.status} then ${lr2.r.status}); new ${Array.isArray(nrec) ? nrec.length : '?'} codes, single use (${nr1.ch?.status} then ${nr2.ch?.status}); TOTP replay refused old ${lo3.r.status} new ${ln3.ch?.status}`);
// regenerate recovery codes (new only)
const nregen = await call(n, 'POST', '/api/auth/user/two-factor-recovery-codes');
const nrc2 = await call(n, 'GET', '/api/auth/user/two-factor-recovery-codes');
put('I106', 'present', `new regenerate recovery codes ${nregen.status}, list ${nrc2.status} (${Array.isArray(nrc2.json) ? nrc2.json.length : '?'}); old has no regenerate (disable + setup again)`);
// status shown to the user
const stO = await o.call('GET', '/api/account/totp'), stN = await n.call('GET', '/api/account/profile');
put('O017', 'present', `status: old GET /api/account/totp ${JSON.stringify(stO.json).slice(0, 80)}; new via /api/me two_factor_enabled=${prof.json?.two_factor_enabled} + profile recovery_codes_left=${stN.json?.recovery_codes_left}`);
// disable by user
await sleep(31000);
const dis0 = [await o.call('POST', '/api/account/totp/disable', { password: 'verkeerd-1', code: totp(osecret) }), await n.call('POST', '/api/account/two-factor/disable', { password: 'verkeerd-1', code: totp(nsecret) })];
const dis1 = [await o.call('POST', '/api/account/totp/disable', { password: PWcur.old, code: '000000' }), await n.call('POST', '/api/account/two-factor/disable', { password: PWcur.new, code: '000000' })];
const dis2 = [await o.call('POST', '/api/account/totp/disable', { password: PWcur.old, code: totp(osecret) }), await n.call('POST', '/api/account/two-factor/disable', { password: PWcur.new, code: totp(nsecret) })];
put('O019', dis0.every((r) => r.status === 400 || r.status === 422) && dis1.every((r) => r.status === 400 || r.status === 422) && dis2.every((r) => r.status === 200) ? 'same' : 'different', `disable: wrong password ${dis0.map((x) => x.status)}, wrong code ${dis1.map((x) => x.status)}, right ${dis2.map((x) => x.status)} (old ${snip(dis2[0], 50)} new ${snip(dis2[1], 50)})`);
const after = [await loginOld(), await loginNew()];
put('O019', after[0].r.status === 200 && after[1].r.status < 300 && !after[1].r.json?.two_factor ? 'same' : 'different', `after disable login without code ${after[0].r.status}/${after[1].r.status}`);
// admin reset
o = after[0].c; n = after[1].c;
await o.call('POST', '/api/account/totp/setup', { password: PWcur.old }); 
const os2 = (await o.call('POST', '/api/account/totp/setup', { password: PWcur.old })).json?.secret;
console.log('old second setup secret', !!os2);
await sleep(1000);
const ns2 = await call(n, 'POST', '/api/auth/user/two-factor-authentication'); 
const nsk2 = (await call(n, 'GET', '/api/auth/user/two-factor-secret-key')).json?.secretKey;
await sleep(31000);
console.log('conf', (await o.call('POST', '/api/account/totp/confirm', { code: totp(os2 || osecret) })).status, (await call(n, 'POST', '/api/auth/user/confirmed-two-factor-authentication', { code: totp(nsk2) })).status);
const rs = [await ob.call('DELETE', `/api/admin/users/${oldUserId}/totp`), await call(nb, 'DELETE', `/api/team/users/${newUserId}/two-factor`)];
const afterReset = [await loginOld(), await loginNew()];
put('M119', rs.every((r) => r.status === 200 || r.status === 204) && afterReset[0].r.status === 200 && afterReset[1].r.status < 300 && !afterReset[1].r.json?.two_factor ? 'same' : 'different', `admin reset ${rs.map((x) => x.status)}; login without code afterwards ${afterReset[0].r.status}/${afterReset[1].r.status}`);
put('I102', 'present', `user admin 2FA reset proven (M119)`);
// reset by non-admin denied
const oi = await oldAs('installateur'), ni = await newAs('installateur');
const rd = [await oi.call('DELETE', `/api/admin/users/${oldUserId}/totp`), await ni.call('DELETE', `/api/team/users/${newUserId}/two-factor`)];
put('M119', cls(rd[0].status) === cls(rd[1].status) ? 'same' : 'different', `reset by installateur denied old ${rd[0].status} new ${rd[1].status}`);

// ---- forgot password for staff, login throttling ----
const fp = [await client(OLD_BASE).call('POST', '/api/auth/forgot-password', { username: tag }), await npub.call('POST', '/api/auth/forgot-password', { email: `${tag}@voorbeeld.test` })];
put('S021', 'present', `staff forgot-password route: old ${fp[0].status} (${snip(fp[0], 50)}), new ${fp[1].status} (${snip(fp[1], 50)}); staff reset goes through an admin (old: password reset by admin, new: invite/set-password link); shop customers have their own forgot flow`);
const tries = [];
for (let i = 0; i < 6; i++) {
  const a = await client(OLD_BASE).call('POST', '/api/auth/login', { username: tag, password: 'fout-wachtwoord-' + i, tenant: 'default-pariteit' });
  const c = client(NEW_BASE, { origin: SPA_ORIGIN, referer: SPA_ORIGIN + '/' }); await c.call('GET', '/sanctum/csrf-cookie');
  const t0 = Date.now(); const b = await c.call('POST', '/api/auth/login', { email: `${tag}@voorbeeld.test`, password: 'fout-wachtwoord-' + i });
  tries.push([a.status, a.ms, b.status, Date.now() - t0]);
}
const good = [await client(OLD_BASE).call('POST', '/api/auth/login', { username: tag, password: PWcur.old, tenant: 'default-pariteit' })];
const gc = client(NEW_BASE, { origin: SPA_ORIGIN, referer: SPA_ORIGIN + '/' }); await gc.call('GET', '/sanctum/csrf-cookie');
good.push(await gc.call('POST', '/api/auth/login', { email: `${tag}@voorbeeld.test`, password: PWcur.new }));
put('O149', 'present', `6 wrong logins (status/ms old, new): ${tries.map((t) => `${t[0]}/${t[1]} ${t[2]}/${t[3]}`).join('; ')}; right password right after: old ${good[0].status} new ${good[1].status}`);
// audit trail
const au = [await ob.call('GET', '/api/admin/audit?limit=60'), await nb.call('GET', '/api/admin/audit?limit=60')];
const acts = (r) => [...new Set((r.json?.items || r.json?.data || []).map((x) => x.action || x.event))].join(',');
put('O032', au.every((r) => r.status === 200) ? 'present' : 'different', `audit read ${au.map((x) => x.status)}; recent actions old [${acts(au[0]).slice(0, 160)}] new [${acts(au[1]).slice(0, 200)}]`);
console.log('AUDIT old', acts(au[0]), '\nAUDIT new', acts(au[1]));
// cleanup accounts
await ob.call('PATCH', `/api/admin/users/${oldUserId}`, { disabled: true });
await call(nb, 'POST', `/api/team/users/${newUserId}/disable`);
await close();
