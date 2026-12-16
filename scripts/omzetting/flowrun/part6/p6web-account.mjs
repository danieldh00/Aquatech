// Part 6 webshop: shop account flows on both sides through the shop pages: register + confirm mail, resend confirmation,
// forgot/reset password, business request + approval by an admin, business prices after approval.
import fs from 'fs';
import { shopClient, OLD, NEWSHOP, field, wait, oldMails, newMails, subjectOf, oldMain, new8010, db } from './p6web-lib.mjs';
const strip = (h) => h.replace(/<script[\s\S]*?<\/script>|<style[\s\S]*?<\/style>/g, '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
const qp = (s) => s.replace(/=\r?\n/g, '').replace(/=([0-9A-F]{2})/g, (_, h) => String.fromCharCode(parseInt(h, 16)));
const ent = (s) => s.replace(/&amp;/g, '&');
const stamp = Date.now();
const out = { old: {}, new: {} };
const dbs = { old: await db('old'), new: await db('new') };
const mailsOf = (side, key) => (side === 'old' ? oldMails(key).map((m) => qp(m)) : newMails(key).map((m) => ent(m)));
for (const [side, base] of [['old', OLD], ['new', NEWSHOP]]) {
  const log = out[side];
  const s = shopClient(base);
  const email = `p6web-acc3-${side}${stamp}@voorbeeld.test`;
  const pw = 'Tuin-Plan-2026!';
  const reg = await s.page('/registreren/'); await wait(3500);
  const r = await s.submit('/registreren/', { displayName: 'P6web Acc', email, password: pw, password2: pw, opened: field(reg.html, 'opened'), website: '' });
  log.register = [r.status, strip(r.html.slice(r.html.indexOf('<main'))).slice(0, 120)];
  log.accountBefore = (await s.page('/account/')).status;
  // login before confirm
  const s2 = shopClient(base);
  const lg = await s2.submit('/inloggen/', { login: email, password: pw });
  log.loginUnconfirmed = [lg.status, strip(lg.html).match(/bevestig[^.]*\./i)?.[0]?.slice(0, 120)];
  await wait(1500);
  let mails = mailsOf(side, email);
  log.mails1 = mails.map(subjectOf);
  const link = mails[0]?.match(/https?:\/\/localhost:33\d\d\/e-mail-bevestigen\/[^\s<"']*/)?.[0];
  // resend from a not-yet-confirmed session? (the account page needs a session; login refused: use resend via login attempt mail count)
  log.mailsAfterLoginAttempt = mailsOf(side, email).map(subjectOf);
  const mails2 = mailsOf(side, email);
  const lastLink = [...mails2].reverse().map((m) => m.match(/https?:\/\/localhost:33\d\d\/e-mail-bevestigen\/[^\s<"']*/)?.[0]).find(Boolean) || link;
  const fields = side === 'old' ? { token: new URL(lastLink).hash.replace('#t=', '') } : Object.fromEntries(new URL(lastLink).searchParams);
  const cf = await s.submit('/e-mail-bevestigen/', fields);
  log.confirm = [cf.status, strip(cf.html.slice(cf.html.indexOf('<main'))).slice(0, 100)];
  const cf2 = await s.submit('/e-mail-bevestigen/', fields); log.confirmAgain = [cf2.status, strip(cf2.html.slice(cf2.html.indexOf('<main'))).slice(0, 100)];
  const lg2 = await s2.submit('/inloggen/', { login: email, password: pw }); log.loginConfirmed = [lg2.status, lg2.location];
  // forgot password
  const fpClient = shopClient(base); const fpPage = await fpClient.page('/wachtwoord-vergeten/'); await wait(3500);
  const fp = await fpClient.submit('/wachtwoord-vergeten/', { email, website: '', opened: field(fpPage.html, 'opened') });
  log.forgot = [fp.status, strip(fp.html.slice(fp.html.indexOf('<main'))).slice(0, 140)];
  await wait(2000);
  mails = mailsOf(side, email);
  log.mailsAll = mails.map(subjectOf);
  const resetMail = mails.find((m) => /wachtwoord/i.test(subjectOf(m)));
  const resetLink = resetMail?.match(/https?:\/\/localhost:33\d\d\/wachtwoord-herstellen\/[^\s<"']*/)?.[0];
  log.resetLink = Boolean(resetLink);
  if (resetLink) {
    const url = new URL(resetLink);
    const f2 = side === 'old' ? { token: url.hash.replace('#t=', ''), email, password: 'Nieuw-Plan-2027!x', password2: 'Nieuw-Plan-2027!x' } : { token: url.searchParams.get('token'), email: url.searchParams.get('email') || email, password: 'Nieuw-Plan-2027!x', password2: 'Nieuw-Plan-2027!x' };
    const rs = await shopClient(base).submit('/wachtwoord-herstellen/', f2); log.reset = [rs.status, strip(rs.html.slice(rs.html.indexOf('<main'))).slice(0, 120)];
    const rs2 = await shopClient(base).submit('/wachtwoord-herstellen/', f2); log.resetAgain = [rs2.status, strip(rs2.html.slice(rs2.html.indexOf('<main'))).slice(0, 120)];
    log.loginOld = (await shopClient(base).submit('/inloggen/', { login: email, password: pw })).status;
    const sn = shopClient(base); const ln = await sn.submit('/inloggen/', { login: email, password: 'Nieuw-Plan-2027!x' }); log.loginNew = [ln.status, ln.location];
    // business request
    await wait(1000);
    const bz = await sn.submit('/account/zakelijk/', { companyName: 'P6web BV', kvkNumber: '12345678', vatNumber: '' });
    log.business = [bz.status, bz.location, strip(bz.html).slice(0, 100)];
    await wait(1500);
    const shopMails = side === 'old' ? oldMails('P6web BV').map(subjectOf) : newMails('P6web BV').map(subjectOf);
    log.businessMails = shopMails;
    log.accountPage = strip((await sn.page('/account/')).html.slice(0)).match(/zakelijk[^.]{0,120}/i)?.[0];
    // approval by admin
    if (side === 'old') {
      const old = await oldMain();
      const userId = await dbs.old.one('select id from aquatech.users where lower(email)=lower($1)', [email]);
      log.userId = userId;
      const ap = await old.call('PATCH', `/api/customers/${userId}`, { customerGroup: 'zakelijk', companyName: 'P6web BV', kvkNumber: '12345678' });
      log.approve = [ap.status, ap.status >= 300 ? ap.buf.toString().slice(0, 200) : ''];
      log.groupAfter = await dbs.old.one("select customer_group from aquatech.users where id=$1", [userId]);
    } else {
      const n = await new8010();
      const su = await n.call('GET', '/api/price-agreements/sign-ups'); log.signups = [su.status, JSON.stringify(su.json).slice(0, 300)];
      const customerId = await dbs.new.one('select c.id from hub.customers c join hub.users u on u.id=c.user_id where lower(u.email)=lower($1)', [email]).catch(() => null);
      log.customerId = customerId;
      const groups = (await n.call('GET', '/api/price-agreements')).json;
      log.groups = JSON.stringify(groups).slice(0, 300);
    }
  }
}
console.log(JSON.stringify(out, null, 1));
fs.writeFileSync('/tmp/p6web/account-result.json', JSON.stringify(out, null, 1));
await dbs.old.close(); await dbs.new.close();
