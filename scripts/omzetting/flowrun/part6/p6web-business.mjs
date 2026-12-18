// Part 6 webshop: business request -> mail to shop -> approval by admin -> business price in the cart (consumer vs business view).
import fs from 'fs';
import { shopClient, OLD, NEWSHOP, field, wait, oldMails, newMails, subjectOf, oldMain, new8010, db } from './p6web-lib.mjs';
const strip = (h) => h.replace(/<script[\s\S]*?<\/script>|<style[\s\S]*?<\/style>/g, '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
const qp = (s) => s.replace(/=\r?\n/g, '').replace(/=([0-9A-F]{2})/g, (_, h) => String.fromCharCode(parseInt(h, 16)));
const ent = (s) => s.replace(/&amp;/g, '&');
const dbs = { old: await db('old'), new: await db('new') };
const old = await oldMain(); const n = await new8010();
const stamp = Date.now(); const out = { old: {}, new: {} };
const cartText = async (s) => { await s.submit('/winkelwagen/', { action: 'add', code: 'DRIP-PIN', qty: '3' }); const c = await s.page('/winkelwagen/'); return strip(c.html.slice(c.html.indexOf('Winkelwagen Artikel') > 0 ? c.html.indexOf('<main') : 0)).match(/Artikelnr\.: DRIP-PIN[^A-Za-z]{0,120}/)?.[0] + ' | ' + strip(c.html).match(/Totaal (incl|excl)\. btw[^A-Z]{0,40}/g)?.join(' / '); };
for (const [side, base] of [['old', OLD], ['new', NEWSHOP]]) {
  const log = out[side];
  const email = `p6web-biz-${side}${stamp}@voorbeeld.test`, pw = 'Tuin-Plan-2026!';
  const s = shopClient(base);
  const reg = await s.page('/registreren/'); await wait(3500);
  await s.submit('/registreren/', { displayName: 'P6web Biz', email, password: pw, password2: pw, opened: field(reg.html, 'opened'), website: '' });
  await wait(1500);
  const mails = side === 'old' ? oldMails(email).map(qp) : newMails(email).map(ent);
  const link = mails.map((m) => m.match(/https?:\/\/localhost:33\d\d\/e-mail-bevestigen\/[^\s<"']*/)?.[0]).find(Boolean);
  const fields = side === 'old' ? { token: new URL(link).hash.replace('#t=', '') } : Object.fromEntries(new URL(link).searchParams);
  await s.submit('/e-mail-bevestigen/', fields);
  const sn = shopClient(base); const lg = await sn.submit('/inloggen/', { login: email, password: pw }); log.login = lg.status;
  log.consumerCart = await cartText(sn);
  const acc = await sn.page('/account/'); await wait(3500);
  const bz = await sn.submit('/account/zakelijk/', { companyName: 'P6web BV', kvkNumber: '12345678', vatNumber: '', opened: field(acc.html, 'opened') }); log.request = [bz.status, bz.location];
  await wait(2000);
  log.shopMails = side === 'old' ? oldMails('P6web BV').map(subjectOf) : newMails('P6web BV').map(subjectOf);
  log.accountPage = strip((await sn.page('/account/')).html).match(/(zakelijk account[^.]{0,80})/i)?.[0];
  if (side === 'old') {
    const userId = await dbs.old.one('select id from aquatech.users where lower(email)=lower($1)', [email]);
    const ap = await old.call('PATCH', `/api/customers/${userId}`, { customerGroup: 'zakelijk', companyName: 'P6web BV', kvkNumber: '12345678' }); log.approve = ap.status;
  } else {
    const su = (await n.call('GET', '/api/price-agreements/sign-ups')).json;
    const mine = su.data.find((x) => x.email === email); log.signupSeen = Boolean(mine);
    const ap = await n.call('POST', `/api/price-agreements/sign-ups/${mine?.id}`, { price_group_id: su.groups.find((g) => g.name === 'Basis').id }); log.approve = [ap.status, ap.status >= 300 ? ap.buf.toString().slice(0, 200) : ''];
  }
  await wait(1500);
  const after = shopClient(base); await after.submit('/inloggen/', { login: email, password: pw });
  log.businessCart = await cartText(after);
  await wait(1500);
  log.mailsAll = (side === 'old' ? oldMails(email) : newMails(email)).map(subjectOf);
  log.accountAfter = strip((await after.page('/account/')).html).match(/(zakelijk[^.]{0,100})/i)?.[0];
}
console.log(JSON.stringify(out, null, 1));
fs.writeFileSync('/tmp/p6web/business-result.json', JSON.stringify(out, null, 1));
await dbs.old.close(); await dbs.new.close();
