// Log in on both apps as a seeded test account (<env-slug>.<role>); the new app needs 2FA, the code is computed from the secret.
import { client } from './client.mjs';
import crypto from 'crypto';
import fs from 'fs';
import { WORK, NEW_BASE, OLD_BASE, SPA_ORIGIN, seed as readSeed } from './env.mjs';
const seed = readSeed();
function base32(s){const a='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';let bits='';for(const ch of s.replace(/=+$/,'').toUpperCase())bits+=a.indexOf(ch).toString(2).padStart(5,'0');const out=[];for(let i=0;i+8<=bits.length;i+=8)out.push(parseInt(bits.slice(i,i+8),2));return Buffer.from(out);}
export function totp(secret,offset=0){const c=Math.floor(Date.now()/30000)+offset;const b=Buffer.alloc(8);b.writeBigUInt64BE(BigInt(c));const h=crypto.createHmac('sha1',base32(secret)).update(b).digest();const o=h[19]&15;return String((h.readUInt32BE(o)&0x7fffffff)%1e6).padStart(6,'0');}
const secrets = fs.existsSync(`${WORK}/totp.json`) ? JSON.parse(fs.readFileSync(`${WORK}/totp.json`)) : {};
export async function newAs(role) {
  const c = client(NEW_BASE, { origin: SPA_ORIGIN, referer: SPA_ORIGIN + '/' });
  const store = `${WORK}/sess-${role}.json`;
  if (fs.existsSync(store)) {
    for (const [k, v] of JSON.parse(fs.readFileSync(store))) c.jar.set(k, v);
    const probe = await c.call('GET', '/api/me');
    if (probe.status === 200) return c;
    c.jar.clear();
  }
  const done = await login(c, role);
  fs.writeFileSync(store, JSON.stringify([...c.jar]));
  return done;
}
async function login(c, role) {
  await c.call('GET', '/sanctum/csrf-cookie');
  const email = `default-pariteit.${role}@voorbeeld.test`;
  let r = await c.call('POST', '/api/auth/login', { email, password: seed.password });
  if (r.json?.two_factor) {
    r = await c.call('POST', '/api/auth/two-factor-challenge', { code: totp(secrets[role]) });
    if (r.status >= 300) throw new Error('2fa challenge ' + r.status);
  } else if (r.status >= 300) throw new Error('new login ' + role + ' ' + r.status + ' ' + r.buf.toString().slice(0, 300));
  const me = await c.call('GET', '/api/settings/modules').then(x=>x.json?.code==='two_factor_required'?x:c.call('GET','/api/quotes'));
  // The API demands 2FA only for admins, but the SPA sends every account without 2FA to the security page (ADR 0013): set it up for every role.
  const profile = await c.call('GET', '/api/me');
  if (me.json?.code === 'two_factor_required' || profile.json?.two_factor_enabled === false) {
    // Admins must confirm 2FA first: switch it on and confirm with a computed code.
    let e = await c.call('POST', '/api/auth/user/two-factor-authentication');
    if (e.status === 423 || e.status === 409) { await c.call('POST', '/api/auth/user/confirm-password', { password: seed.password }); e = await c.call('POST', '/api/auth/user/two-factor-authentication'); }
    const key = await c.call('GET', '/api/auth/user/two-factor-secret-key');
    const secret = key.json?.secretKey;
    const conf = await c.call('POST', '/api/auth/user/confirmed-two-factor-authentication', { code: totp(secret) });
    secrets[role] = secret; fs.writeFileSync(`${WORK}/totp.json`, JSON.stringify(secrets));
    if (conf.status >= 300) throw new Error('2fa confirm ' + conf.status + ' ' + e.status + ' ' + key.status + conf.buf.toString().slice(0,200));
  }
  return c;
}

/**
 * Logs in on the old app.
 * @param {string} role Role suffix of the seeded account (beheerder, installateur, klant1, picker ...).
 * @returns {Promise<object>} Client with session cookie.
 */
export async function oldAs(role) {
  const c = client(OLD_BASE);
  const r = await c.call('POST', '/api/auth/login', { username: `default-pariteit.${role}`, password: seed.password, tenant: seed.slug || 'default-pariteit' });
  if (r.status !== 200) throw new Error('old login ' + role + ' ' + r.status + ' ' + r.buf.toString().slice(0, 200));
  return c;
}
