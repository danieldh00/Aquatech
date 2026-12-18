// F10 section: shop mails to the company (M015 contact form, M013 business account request, M016 quote request).
// Old side: the native storefront on the :3302 process (main tenant, mail to the fake SMTP); new side: the shop API with a shop client key.
import fs from 'fs';
const OLD_SHOP = 'http://localhost:3302';
const NEW_API = 'http://127.0.0.1:8000';
const judged = (mails, comparison) => mails.old.length > 0 && mails.fresh.length > 0 && comparison.recall >= 0.8 && comparison.attachmentTypesEqual !== false;
const key = () => fs.readFileSync('/tmp/flowrun/shop-key', 'utf8').trim();
/** Calls the new shop API as the shop does (client key + visitor fingerprint). */
async function shopApi(method, path, body, extra = {}) {
  const response = await fetch(`${NEW_API}${path}`, { method, headers: { 'content-type': 'application/json', accept: 'application/json', authorization: `Bearer ${key()}`, 'x-shop-visitor': 'flowrun-f10-visitor', ...extra }, body: body === undefined ? undefined : JSON.stringify(body) });
  const text = await response.text();
  return { status: response.status, text, json: (() => { try { return JSON.parse(text); } catch { return null; } })() };
}
/** Posts a form to the old storefront the way a browser does (cookie jar, same-origin headers). */
async function oldForm(path, fields, jar = new Map()) {
  const cookie = () => [...jar].map(([name, value]) => `${name}=${value}`).join('; ');
  const keep = (response) => { for (const line of response.headers.getSetCookie()) { const pair = line.split(';')[0]; jar.set(pair.slice(0, pair.indexOf('=')), pair.slice(pair.indexOf('=') + 1)); } };
  const page = await fetch(OLD_SHOP + path, { headers: { cookie: cookie() }, redirect: 'manual' });
  keep(page);
  const html = await page.text();
  const field = (name) => html.match(new RegExp(`name="${name}" value="([^"]*)"`))?.[1] || '';
  await new Promise((resolve) => setTimeout(resolve, 3200));
  const answer = await fetch(OLD_SHOP + path, { method: 'POST', redirect: 'manual', headers: { 'content-type': 'application/x-www-form-urlencoded', cookie: cookie(), origin: OLD_SHOP, 'sec-fetch-site': 'same-origin' }, body: new URLSearchParams({ opened: field('opened'), website: '', ...fields }) });
  keep(answer);
  return { status: answer.status, location: answer.headers.get('location'), html: await answer.text(), jar, field };
}
export const rows = {
  async M015(_ctx, h) {
    const form = { name: 'Jan Klant', email: 'jan.klant@voorbeeld.test', phone: '0612345678', orderNumber: 'W2026-0042', subject: 'advies', message: 'Ik wil graag advies over een druppelsysteem voor mijn border.' };
    const from = h.mark();
    const oldSent = await oldForm('/contact/', form);
    const newSent = await shopApi('POST', '/api/shop/contact', { name: form.name, email: form.email, phone: form.phone, order_number: form.orderNumber, subject: form.subject, message: form.message, form_ms: 8000, website: '' });
    const mails = await h.settle(from, 1, 9000);
    const comparison = h.pairs(mails)[0] || {};
    h.verdict('M015', 'Webshop contact form to the company', judged(mails, comparison) ? 'same' : 'different', `post ${oldSent.status} ${oldSent.location}/${newSent.status} ${newSent.text.slice(0, 80)}; mails ${mails.old.length}/${mails.fresh.length}; ${h.brief(comparison)}`);
  },
  async M013(_ctx, h) {
    const stamp = Date.now();
    const from = h.mark();
    // Old: the public business request form on the shop home page (company, email, phone, message): no account needed.
    const oldSent = await oldForm('/', {}).then(() => oldForm2('/zakelijk-aanvraag', { company: 'Tuinbedrijf De Bosrand', email: `bosrand-${stamp}@voorbeeld.test`, phone: '0612345678', message: 'Wij willen graag zakelijke prijzen.' }));
    // New: a business account request is made by registering with a company name and KvK number (RegisterController -> BusinessRequestNotice).
    const newSent = await shopApi('POST', '/api/shop/account/register', { name: 'Piet Bosrand', email: `bosrand-new-${stamp}@voorbeeld.test`, password: 'Tuin-Plan-2026!', password_confirmation: 'Tuin-Plan-2026!', phone: '0612345678', company_name: 'Tuinbedrijf De Bosrand', kvk_number: '12345678', form_ms: 9000, website: '' });
    const mails = await h.settle(from, 1, 9000);
    const oldRequest = mails.old.filter((mail) => /zakelijk/i.test(mail.subject));
    const newRequest = mails.fresh.filter((mail) => /zakelijk/i.test(mail.subject));
    const picked = { old: oldRequest, fresh: newRequest };
    const comparison = picked.old.length && picked.fresh.length ? h.pairs(picked)[0] : {};
    h.verdict('M013', 'Business account request: mail to the shop', picked.old.length && picked.fresh.length ? (comparison.recall >= 0.8 ? 'same' : 'present') : 'different',
      `old form ${oldSent.status} ${oldSent.location}; new register ${newSent.status} ${newSent.text.slice(0, 100)}; all subjects old ${JSON.stringify(mails.old.map((m) => m.subject))} new ${JSON.stringify(mails.fresh.map((m) => m.subject))}; ${h.brief(comparison)}`);
  },
};
/** Second form post on the same cookie-less client (the zakelijk form is a plain POST with the hidden honeypot field). */
async function oldForm2(path, fields) {
  const answer = await fetch(OLD_SHOP + path, { method: 'POST', redirect: 'manual', headers: { 'content-type': 'application/x-www-form-urlencoded', origin: OLD_SHOP, 'sec-fetch-site': 'same-origin' }, body: new URLSearchParams({ website: '', ...fields }) });
  return { status: answer.status, location: answer.headers.get('location') };
}
