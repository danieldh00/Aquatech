// F10 section: scheduled mails (M003 quote follow-up, M006 payment reminders, M023 season reminders). The old app only runs
// these in its hourly maintenance round (also once at start), so the :3302 process is restarted after the state is prepared;
// the new app runs the same rounds through artisan tinker (the scheduler calls the same classes).
import { execFileSync, spawn } from 'child_process';
import fs from 'fs';
import path from 'path';

const ROOT = path.resolve(new URL('../../../../..', import.meta.url).pathname);
let shared = null;

/** Prepares the records and settings on both apps, restarts the old :3302 process and runs the rounds; memoized. */
async function ensure({ oldHttp, newHttp }, h) {
  if (shared) return shared;
  const modules = await newHttp.call('GET', '/api/admin/modules');
  await newHttp.call('PUT', '/api/admin/modules', { flags: { ...Object.fromEntries(modules.json.data.map((module) => [module.key, module.on])), 'offerte-opvolging': true, betalingsherinneringen: true, seizoensherinneringen: true } });
  const season = { key: 'winter', title: 'Beregening winterklaar maken', month: 12, day: 10, text: 'De eerste nachtvorst komt eraan. Laat de beregening op tijd winterklaar maken.' };
  await oldHttp.call('PUT', '/api/admin/settings', { seasonReminders: { enabled: true, portalUrl: 'http://localhost:3300/app/portaal/', items: [season] }, quoteFollowUp: { enabled: true, afterDays: 2, maxReminders: 1 }, paymentReminders: { enabled: true, stopAfterDays: 90, steps: [{ key: 'herinnering', enabled: true, days: 7 }, { key: 'aanmaning', enabled: false, days: 21 }, { key: 'laatste_aanmaning', enabled: false, days: 35 }] } });
  await newHttp.call('PUT', '/api/admin/season-reminders', { enabled: true, items: [season] });
  await newHttp.call('PUT', '/api/admin/quote-follow-up', { enabled: true, after_days: 2, max_reminders: 1 });
  const reminders = (await newHttp.call('GET', '/api/invoices/reminders/settings')).json;
  const steps = reminders.steps.map((step) => ({ ...step, enabled: step.key === 'herinnering' }));
  const savedReminders = await newHttp.call('PUT', '/api/invoices/reminders/settings', { ...reminders, steps });
  // The seed already ran this step once: clear the sent-log of the invoice so both apps send again.
  await h.exec("delete from aquatech.invoice_reminders where invoice_id = (select id from aquatech.invoices where number = 'F2026-0002')");
  await h.exec("delete from hub.invoice_reminders where invoice_id = (select id from hub.invoices where number = 'F2026-0002')");
  await h.exec('delete from aquatech.season_reminders_sent');
  await h.exec('delete from hub.season_reminders_sent');
  // Records: quote OF-2026-0006 sent three days ago, invoice F2026-0002 eleven days overdue.
  await h.exec("update aquatech.quotes set sent_at = now() - interval '3 days', followup_count = 0, followup_at = null where number = 'OF-2026-0006'");
  await h.exec("update hub.quotes set sent_at = now() - interval '3 days', followup_count = 0, followup_at = null where number = 'OF-2026-0006'");
  await h.exec("update aquatech.invoices set due_date = '2026-12-05', data = jsonb_set(data, '{dueDate}', '\"2026-12-05\"') where number = 'F2026-0002'");
  await h.exec("update hub.invoices set due_date = '2026-12-05' where number = 'F2026-0002'");
  const from = h.mark();
  // Old: restart the :3302 process; the first maintenance round runs at start.
  const pid = execFileSync('sh', ['-c', 'lsof -ti tcp:3302 || true']).toString().trim();
  if (pid) execFileSync('kill', pid.split('\n'));
  await h.wait(2500);
  const log = fs.openSync('/tmp/flowrun/old3302.log', 'a');
  const env = { ...process.env, MULTITENANCY: '1', CAPTCHA_DISABLED: '1', SETUP_CODE: 'setup123', PORT: '3302', DATABASE_URL: 'postgres://postgres:pw@localhost:5432/parity', DATA_DIR: '/tmp/flowrun/data', SHOP_EMAIL_VERIFICATION: '0', ADMIN_TOTP_REQUIRED: '0', RUN_AS_ROOT: '1', ALLOW_PRIVATE_HOSTS: '1', NODE_EXTRA_CA_CERTS: '/tmp/flowrun/smtp/ca.pem' };
  spawn('node', ['src/server.js'], { cwd: path.join(ROOT, 'hub/backend'), detached: true, stdio: ['ignore', log, log], env }).unref();
  // New: the three rounds once.
  const run = (code) => { try { return execFileSync('php', ['artisan', 'tinker', '--execute', code], { cwd: path.join(ROOT, 'backend'), env: { ...process.env, PATH: `/opt/php85/bin:${process.env.PATH}` } }).toString().trim().slice(-300); } catch (error) { return `error ${String(error.stderr || error).slice(0, 200)}`; } };
  const newRuns = {
    followUp: run('var_dump(app(App\\Domains\\Quotes\\FollowUp\\QuoteFollowUps::class)->run());'),
    reminders: run('var_dump(app(App\\Domains\\Invoices\\Reminders\\PaymentReminders::class)->run());'),
    season: run('var_dump(app(App\\Domains\\ServiceRequests\\Season\\SeasonReminders::class)->run());'),
  };
  const mails = await h.settle(from, 3, 60000);
  shared = { mails, newRuns, savedReminders: savedReminders.status };
  return shared;
}
/** Picks the mails of one kind by subject and compares them. */
function pick(mails, pattern) {
  return { old: mails.old.filter((mail) => pattern.test(mail.subject)), fresh: mails.fresh.filter((mail) => pattern.test(mail.subject)) };
}
/** Verdict from the picked mails. */
function finish(row, what, picked, extra, h) {
  const comparison = picked.old.length && picked.fresh.length ? h.pairs(picked)[0] : {};
  const ok = picked.old.length > 0 && picked.fresh.length > 0 && comparison.recall >= 0.8 && comparison.attachmentTypesEqual !== false;
  h.verdict(row, what, ok ? 'same' : (picked.old.length || picked.fresh.length ? 'different' : 'not run'), `${extra}; mails old ${picked.old.length} new ${picked.fresh.length}; ${h.brief(comparison)}`);
}
export const rows = {
  async M003(ctx, h) {
    const { mails, newRuns } = await ensure(ctx, h);
    finish('M003', 'Quote follow-up mail (OF-2026-0006 sent 3 days ago, after 2 days)', pick(mails, /offerte/i), `new round ${newRuns.followUp.replace(/\s+/g, ' ')}`, h);
  },
  async M006(ctx, h) {
    const { mails, newRuns, savedReminders } = await ensure(ctx, h);
    finish('M006', 'Payment reminder step 1 (invoice F2026-0002, 11 days overdue)', pick(mails, /F2026-0002|factuur/i), `settings saved ${savedReminders}; new round ${newRuns.reminders.replace(/\s+/g, ' ')}`, h);
  },
  async M023(ctx, h) {
    const { mails, newRuns } = await ensure(ctx, h);
    finish('M023', 'Season reminder (item winter, date 10 December)', pick(mails, /winterklaar/), `new round ${newRuns.season.replace(/\s+/g, ' ')}`, h);
  },
};
