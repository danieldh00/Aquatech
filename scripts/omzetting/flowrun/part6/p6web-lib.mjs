// Part 6 webshop helpers: clients for both apps (own instances: old :3310, new :8010, Node shop on new :3311),
// a cookie-keeping shop page client, fake-Mollie control, mail readers. Sandbox only. Prefix p6web- on everything written.
import fs from 'fs';
import { client } from '../lib/client.mjs';
import { newAs } from '../lib/login.mjs';
import { seed } from '../lib/env.mjs';

export const OLD = 'http://localhost:3310';   // old app, shop on /, app on /app
export const NEWAPI = 'http://127.0.0.1:8010';
export const NEWSHOP = 'http://localhost:3311'; // hub storefront on the new shop API
export const MOLLIE = 'http://127.0.0.1:9911';
export const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** Old admin session on my copy of the old database (p6old), where the test tenant is the main tenant (slug swapped). */
export async function oldMain(role = 'beheerder') {
  const http = client(`${OLD}/app`);
  const out = await http.call('POST', '/api/auth/login', { username: `default-pariteit.${role}`, password: seed().password, tenant: 'default' });
  if (out.status !== 200) throw new Error('old main login ' + out.status);
  return http;
}
/** New API client (own instance :8010), logged in as a seeded role (session shared with the other instance). */
export async function newRole(role = 'beheerder') {
  const http = await newAs(role);
  return { call: http.call, jar: http.jar };
}
/** New API client pointed at my instance. */
export async function new8010(role = 'beheerder') {
  const base = await newAs(role);
  const mine = client(NEWAPI, { origin: 'http://localhost:5173', referer: 'http://localhost:5173/' });
  for (const [key, value] of base.jar) mine.jar.set(key, value);
  return mine;
}
/** Fake Mollie state. */
export async function mollieState() { return (await fetch(`${MOLLIE}/__state`)).json(); }
export async function mollieSet(id, status) { return (await fetch(`${MOLLIE}/__set/${id}/${status}`, { method: 'POST' })).json(); }

/** Cookie-keeping shop page client for a shop base URL. */
export function shopClient(base, ip = `10.${Math.floor(Math.random() * 250) + 1}.${Math.floor(Math.random() * 250) + 1}.${Math.floor(Math.random() * 250) + 1}`) {
  const jar = new Map();
  const visitor = { 'cf-connecting-ip': ip }; // each client is its own visitor for the per-visitor limits (sandbox trusts the loopback proxy)
  const keep = (response) => { for (const line of response.headers.getSetCookie()) { const pair = line.split(';')[0]; const at = pair.indexOf('='); jar.set(pair.slice(0, at), pair.slice(at + 1)); } };
  const cookie = () => [...jar].map(([key, value]) => `${key}=${value}`).join('; ');
  const page = async (route) => {
    const response = await fetch(base + route, { redirect: 'manual', headers: { cookie: cookie(), accept: 'text/html', ...visitor } });
    keep(response);
    return { status: response.status, location: response.headers.get('location'), html: await response.text(), headers: response.headers };
  };
  const submit = async (route, fields, extra = {}) => {
    const response = await fetch(base + route, { method: 'POST', redirect: 'manual', headers: { 'content-type': 'application/x-www-form-urlencoded', cookie: cookie(), origin: base, 'sec-fetch-site': 'same-origin', ...visitor, ...extra }, body: new URLSearchParams(fields) });
    keep(response);
    return { status: response.status, location: response.headers.get('location'), html: await response.text(), headers: response.headers };
  };
  const raw = async (route, method, body, headers = {}) => {
    const response = await fetch(base + route, { method, redirect: 'manual', headers: { cookie: cookie(), origin: base, 'sec-fetch-site': 'same-origin', ...visitor, ...headers }, body });
    keep(response);
    return { status: response.status, location: response.headers.get('location'), buf: Buffer.from(await response.arrayBuffer()), headers: response.headers };
  };
  return { page, submit, raw, jar, cookie };
}
export const field = (html, name) => html.match(new RegExp(`name="${name}" value="([^"]*)"`))?.[1] || '';
/** Text of the mails of the old fake SMTP that mention a string (full eml). */
export function oldMails(match) {
  const dir = '/tmp/p6web/work/oldmail';
  if (!fs.existsSync(dir)) return [];
  return fs.readdirSync(dir).filter((file) => file.endsWith('.eml')).sort().map((file) => fs.readFileSync(`${dir}/${file}`, 'latin1')).filter((text) => text.includes(match));
}
/** Subject + decoded-ish blocks of mails in the new Laravel log that mention a string. */
export function newMails(match) {
  const log = fs.readFileSync('/home/user/Aquatech/backend/storage/logs/laravel.log', 'latin1');
  return log.split(/(?=^\[\d{4}-\d\d-\d\d[ T])/m).filter((block) => block.includes('Subject:') && block.includes(match));
}
export const subjectOf = (text) => (text.match(/^Subject: (.+)$/m) || [])[1] || '';
export const results = {};
export function verdict(row, v, evidence, tak = '') { results[row] = [v, evidence, tak]; console.log(`[${row}] ${v}: ${evidence.slice(0, 220)}`); }
export function saveResults(name) {
  fs.mkdirSync('/mnt/project-files/pariteit-flowrun/scripts/deel6', { recursive: true });
  const file = `/mnt/project-files/pariteit-flowrun/scripts/deel6/${name}`;
  const old = fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, 'utf8')) : {};
  fs.writeFileSync(file, JSON.stringify({ ...old, ...results }, null, 1));
}
export { seed };
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const pg = require('/home/user/Aquatech/hub/backend/node_modules/pg');
/** Database helper per side: old = p6old schema aquatech, new = parity schema hub. */
export async function db(side) {
  const pgClient = new pg.Client({ connectionString: side === 'old' ? 'postgres://postgres:pw@localhost:5432/p6old' : 'postgres://postgres:pw@localhost:5432/parity' });
  await pgClient.connect();
  return { all: async (sql, params = []) => (await pgClient.query(sql, params)).rows, one: async (sql, params = []) => (await pgClient.query({ text: sql, values: params, rowMode: 'array' })).rows[0]?.[0] ?? null, exec: async (sql, params = []) => (await pgClient.query(sql, params)).rowCount, close: () => pgClient.end() };
}
export const form = (html, action) => {
  const match = html.match(new RegExp(`<form[^>]*action="[^"]*${action}[^"]*"[\\s\\S]*?</form>`));
  return match ? match[0] : '';
};
export const inputs = (formHtml) => Object.fromEntries([...formHtml.matchAll(/<(?:input|select|textarea)[^>]*name="([^"]+)"[^>]*>/g)].map((match) => [match[1], match[0].match(/value="([^"]*)"/)?.[1] || '']));

const qpDecode = (text) => text.replace(/=\r?\n/g, '').replace(/=([0-9A-F]{2})/g, (_, hex) => String.fromCharCode(parseInt(hex, 16)));
/** Registers, confirms through the mailed link and logs in a shop customer on a side. Returns the logged-in shop client and its email. */
export async function customer(side, label = 'cust') {
  const base = side === 'old' ? OLD : NEWSHOP;
  const email = `p6web-${label}-${side}${Date.now()}@voorbeeld.test`, password = 'Tuin-Plan-2026!';
  const s = shopClient(base);
  const reg = await s.page('/registreren/'); await wait(3500);
  await s.submit('/registreren/', { displayName: 'P6web Klant', email, password, password2: password, opened: field(reg.html, 'opened'), website: '' });
  let link;
  for (let i = 0; i < 8 && !link; i++) {
    await wait(500);
    const mails = side === 'old' ? oldMails(email).map(qpDecode) : newMails(email).map((m) => m.replace(/&amp;/g, '&'));
    link = mails.map((m) => m.match(/https?:\/\/localhost:33\d\d\/e-mail-bevestigen\/[^\s<"']*/)?.[0]).find(Boolean);
  }
  const fields = side === 'old' ? { token: new URL(link).hash.replace('#t=', '') } : Object.fromEntries(new URL(link).searchParams);
  await s.submit('/e-mail-bevestigen/', fields);
  const session = shopClient(base);
  const login = await session.submit('/inloggen/', { login: email, password });
  if (login.status >= 400) throw new Error(`customer login ${side} ${login.status}`);
  return { shop: session, email, password };
}
