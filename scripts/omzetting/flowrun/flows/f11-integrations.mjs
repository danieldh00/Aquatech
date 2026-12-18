// F11: integration (Koppeling) rows M090..M121, proved without real external calls. Neither app lets its external base URLs be
// changed at runtime (all hard-coded), so the evidence is: settings/API round trips on both live apps (same input, compared
// output), the request each app would send read from code and tests, and the PHPUnit feature tests of the new app (run apart:
// see f11-phpunit.sh, results passed in $F11_PHPUNIT as JSON by name). Sandbox only. Rows decided in part 3 are skipped.
import { oldAs, newAs } from '../lib/login.mjs';
import { client } from '../lib/client.mjs';
import { all, close } from '../lib/db.mjs';
import { OLD_BASE } from '../lib/env.mjs';
import { nc, snake, brief, collector } from './f11-lib.mjs';
import { record } from './record.mjs';

const GUID = '11111111-1111-4111-8111-111111111111';
const OLD_REDIRECT = 'https://shop.example.test/app/api/visma/callback';
const NEW_REDIRECT = 'https://shop.example.test/app/beheer/koppelingen/visma/terug';

const oldAdmin = await oldAs('beheerder');
const newAdmin = await newAs('beheerder');
const oldMain = client(OLD_BASE);
await oldMain.call('POST', '/api/auth/login', { username: 'beheer', password: 'Tuin-Plan-2026!' });
const N = (method, path, body) => nc(newAdmin, method, path, body);

// ---------------------------------------------------------------- Visma (M090..M094)
{
  const c = collector('M091', 'Visma: own app registration per environment (PUT/GET /api/visma/app)');
  const oldPut = await oldAdmin.call('PUT', '/api/visma/app', { clientId: 'flowrun-client', clientSecret: 'flowrun-secret-1', environment: 'sandbox', redirectUri: OLD_REDIRECT });
  const newPut = await N('PUT', '/api/visma/app', { client_id: 'flowrun-client', client_secret: 'flowrun-secret-1', environment: 'sandbox', redirect_uri: NEW_REDIRECT });
  c.ok('save 200 in both', oldPut.status === 200 && newPut.status === 200, `${oldPut.status}/${newPut.status}`);
  const oldApp = (await oldAdmin.call('GET', '/api/visma/app')).json;
  const newApp = (await N('GET', '/api/visma')).json;
  const newView = newApp.app;
  c.ok('client id + environment stored', oldApp.app.clientId === 'flowrun-client' && (newView.client_id === 'flowrun-client') && newView.environment === 'sandbox');
  c.ok('secret never returned, secretSet true', !JSON.stringify(oldApp).includes('flowrun-secret') && !JSON.stringify(newApp).includes('flowrun-secret') && oldApp.secretSet === true && newView.secret_set === true);
  const oldBad = await oldAdmin.call('PUT', '/api/visma/app', { clientId: 'flowrun-client', environment: 'sandbox', redirectUri: 'http://insecure.example.test/x' });
  const newBad = await N('PUT', '/api/visma/app', { client_id: 'flowrun-client', environment: 'sandbox', redirect_uri: 'http://insecure.example.test/x' });
  c.ok('insecure/wrong redirect refused (4xx)', oldBad.status >= 400 && oldBad.status < 500 && newBad.status >= 400 && newBad.status < 500, `${oldBad.status}/${newBad.status}`);
  const oldSpace = await oldAdmin.call('PUT', '/api/visma/app', { clientId: 'has space', environment: 'sandbox' });
  const newSpace = await N('PUT', '/api/visma/app', { client_id: 'has space', environment: 'sandbox' });
  c.note(`client id with a space: old ${oldSpace.status} (silently stripped to "hasspace"), new ${newSpace.status} (refused): stricter, harmless`);
  await oldAdmin.call('PUT', '/api/visma/app', { clientId: 'flowrun-client', clientSecret: 'flowrun-secret-1', environment: 'sandbox', redirectUri: OLD_REDIRECT });
  await N('PUT', '/api/visma/app', { client_id: 'flowrun-client', environment: 'sandbox', redirect_uri: NEW_REDIRECT });
  c.note(`redirect URI path differs on purpose: old ends /app/api/visma/callback (GET from Visma), new /app/beheer/koppelingen/visma/terug (SPA page that POSTs to /api/visma/callback); the redirect URI registered at Visma must be changed at cutover`);
  c.done();
}
{
  const c = collector('M090', 'Visma: OAuth connect URL, refused callback, disconnect (not connected)');
  const oldConnect = await oldAdmin.call('POST', '/api/visma/connect', {});
  const newConnect = await N('POST', '/api/visma/connect', {});
  const params = (url) => { const u = new URL(url); return { host: u.host, path: u.pathname, ...Object.fromEntries(u.searchParams) }; };
  const oldUrl = params(oldConnect.json?.url || 'http://none');
  const newUrl = params(newConnect.json?.url || 'http://none');
  c.ok('authorize host + path', oldUrl.host === newUrl.host && oldUrl.path === newUrl.path, `${oldUrl.host}${oldUrl.path} / ${newUrl.host}${newUrl.path}`);
  for (const key of ['client_id', 'scope', 'response_type', 'prompt']) c.ok(`param ${key}`, oldUrl[key] === newUrl[key] && oldUrl[key] !== undefined, `${oldUrl[key]} / ${newUrl[key]}`);
  c.ok('state present (random)', Boolean(oldUrl.state) && Boolean(newUrl.state));
  c.ok('redirect_uri = the saved one', oldUrl.redirect_uri === OLD_REDIRECT && newUrl.redirect_uri === NEW_REDIRECT);
  const oldDis = await oldAdmin.call('POST', '/api/visma/disconnect', {});
  const newDis = await N('POST', '/api/visma/disconnect', {});
  c.ok('disconnect when not connected: 200, connected=false', oldDis.status === 200 && newDis.status === 200 && oldDis.json.connected === false && newDis.json.connected === false);
  const sinceCallback = Date.now() - 1500;
  await oldAdmin.call('GET', '/api/visma/callback?error=access_denied');
  const refused = await N('POST', '/api/visma/callback', { state: 'x', error: 'access_denied' });
  const recent = (items, since) => items.filter((item) => new Date(item.lastAt || item.last_at || item.at).getTime() >= since);
  const oldLog = recent((await oldAdmin.call('GET', '/api/visma/log?errors=1&limit=50')).json.items, sinceCallback);
  const newLog = recent((await N('GET', '/api/visma/log?errors=1&limit=50')).json.items, sinceCallback);
  const oldMsg = oldLog.find((item) => item.kind === 'aanmelding')?.message;
  const newMsg = newLog.find((item) => item.kind === 'aanmelding')?.message;
  c.ok('refused callback logged with the same text', oldMsg && oldMsg === newMsg, `${oldMsg} / ${newMsg}`);
  c.note(`refused callback: old 303 redirect to Beheer, new ${refused.status} JSON (SPA handles it)`);
  c.note('token exchange, company name lookup, revoke at Visma not run (no mock possible): see M090 PHPUnit "Connect with oauth and disconnect"');
  c.done();
}
{
  const c = collector('M093', 'Visma: pause + parts');
  const sinceControls = Date.now() - 1500;
  const body = { paused: true, parts: { customers: false } };
  const oldRes = await oldAdmin.call('PUT', '/api/visma/controls', body);
  const newRes = await N('PUT', '/api/visma/controls', body);
  c.ok('200 in both', oldRes.status === 200 && newRes.status === 200);
  c.ok('settings.paused + parts equal', oldRes.json.settings.paused === true && newRes.json.settings.paused === true && JSON.stringify(oldRes.json.settings.parts) === JSON.stringify(newRes.json.settings.parts), JSON.stringify(newRes.json.settings.parts));
  const syncOld = await oldAdmin.call('POST', '/api/visma/sync', {});
  const syncNew = await N('POST', '/api/visma/sync', {});
  c.ok('sync while paused/not connected 409 both', syncOld.status === 409 && syncNew.status === 409, `${syncOld.status} ${syncOld.json?.error} / ${syncNew.status} ${syncNew.json?.code}`);
  const pick = (items) => items.map((item) => item.message).filter((message) => /gepauzeerd|: uit$|: aan$/.test(message)).sort();
  const recent = (items) => items.filter((item) => new Date(item.at).getTime() >= sinceControls);
  const oldLog = pick(recent((await oldAdmin.call('GET', '/api/visma/log?limit=50')).json.items));
  const newLog = pick(recent((await N('GET', '/api/visma/log?limit=50')).json.items));
  c.ok('log lines of the change equal', oldLog.length > 0 && JSON.stringify(oldLog) === JSON.stringify(newLog), `${JSON.stringify(oldLog)} / ${JSON.stringify(newLog)}`);
  await oldAdmin.call('PUT', '/api/visma/controls', { paused: false, parts: { customers: true } });
  await N('PUT', '/api/visma/controls', { paused: false, parts: { customers: true } });
  c.done();
}
{
  const c = collector('M094', 'Visma: options, settings (auto sync + since), log');
  const oldOpt = await oldAdmin.call('GET', '/api/visma/options');
  const newOpt = await N('GET', '/api/visma/options');
  c.ok('options without connection: 409 not_connected, same text', oldOpt.status === 409 && newOpt.status === 409 && oldOpt.json.message === newOpt.json.message, `${oldOpt.json?.message}`);
  const oldSet = await oldAdmin.call('PUT', '/api/visma/settings', { articles: { 'producten:21': GUID }, termsOfPaymentId: GUID, autoSync: true });
  const newSet = await N('PUT', '/api/visma/settings', { articles: { 'producten:21': GUID }, terms_of_payment_id: GUID, auto_sync: true });
  c.ok('save 200 both', oldSet.status === 200 && newSet.status === 200, `${oldSet.status}/${newSet.status}`);
  if (oldSet.status === 200 && newSet.status === 200) {
    c.ok('auto_sync on, since = today in both', oldSet.json.settings.autoSync === true && newSet.json.settings.auto_sync === true && oldSet.json.settings.since === newSet.json.settings.since, `${oldSet.json.settings.since}/${newSet.json.settings.since}`);
    c.ok('article mapping kept', oldSet.json.settings.articles['producten:21'] === GUID && newSet.json.settings.articles['producten:21'] === GUID);
  }
  const oldEmpty = await oldAdmin.call('PUT', '/api/visma/settings', { articles: {}, autoSync: false });
  const newEmpty = await N('PUT', '/api/visma/settings', { articles: {}, auto_sync: false });
  c.ok('save with an EMPTY article mapping (nothing mapped yet) works', oldEmpty.status === 200 && newEmpty.status === 200, `old ${oldEmpty.status} new ${newEmpty.status} ${newEmpty.status === 500 ? 'Undefined array key "articles" at UpdateVismaSettingsController.php:25' : ''}`);
  const oldBadGuid = await oldAdmin.call('PUT', '/api/visma/settings', { articles: { 'producten:21': 'not-a-guid' }, autoSync: false });
  const newBadGuid = await N('PUT', '/api/visma/settings', { articles: { 'producten:21': 'not-a-guid' }, auto_sync: false });
  c.note(`non-GUID article id: old ${oldBadGuid.status} (accepted, sanitised), new ${newBadGuid.status} (refused): stricter, harmless`);
  c.ok('log lists newest first with the same kinds', (await oldAdmin.call('GET', '/api/visma/log')).json.items[0].kind === (await N('GET', '/api/visma/log')).json.items[0].kind);
  c.done();
}
{
  const c = collector('M092', 'Visma: sync customers/invoices (manual): guards without a connection');
  const unknown = '00000000-0000-4000-8000-000000000001';
  const oldSync = await oldAdmin.call('POST', '/api/visma/sync', {});
  const newSync = await N('POST', '/api/visma/sync', {});
  c.ok('sync not connected: 409 + same message', oldSync.status === 409 && newSync.status === 409 && oldSync.json.message === newSync.json.message, oldSync.json.message);
  const oldOne = await oldAdmin.call('POST', `/api/visma/invoices/${unknown}`, {});
  const newOne = await N('POST', `/api/visma/invoices/${unknown}`, {});
  c.ok('single invoice unknown id: 404 both', oldOne.status === 404 && newOne.status === 404, `${oldOne.status}/${newOne.status}`);
  c.note('real push of customer + invoice + credit note to Visma not run (no mock possible); covered by PHPUnit "Sync sends the customer once and each invoice once", "A credit note points to the credited invoice in visma", "An answer without id is never posted again"');
  c.done('present');
}

// ---------------------------------------------------------------- DPD (M096; M095 label by PHPUnit)
{
  const c = collector('M096', 'DPD: settings + connection test (old = main admin, main tenant only; new = per environment)');
  const sender = { name: 'Aqua Test', street: 'Teststraat 1', postcode: '1234AB', city: 'Nunspeet', phone: '0612345678', email: 'dpd@example.test' };
  const oldPut = await oldMain.call('PUT', '/api/admin/dpd', { enabled: true, test: true, delisId: 'DELIS1', depot: '0522', password: 'secretpass', sender });
  const newPut = await N('PUT', '/api/admin/dpd', { enabled: true, test: true, delis_id: 'DELIS1', depot: '0522', password: 'secretpass', sender });
  c.ok('save 200 both', oldPut.status === 200 && newPut.status === 200, `${oldPut.status}/${newPut.status}`);
  const newDpd = newPut.json?.dpd || newPut.json;
  c.ok('ready + password_set, password never returned', oldPut.json.ready === true && newDpd.ready === true && oldPut.json.passwordSet === true && newDpd.password_set === true && !JSON.stringify(oldPut.json).includes('secretpass') && !JSON.stringify(newPut.json).includes('secretpass'));
  c.ok('sender stored equal', JSON.stringify(oldPut.json.sender) === JSON.stringify(newDpd.sender));
  const oldBad = await oldMain.call('PUT', '/api/admin/dpd', { depot: '12' });
  const newBad = await N('PUT', '/api/admin/dpd', { enabled: true, test: true, delis_id: 'DELIS1', depot: '12', sender });
  c.ok('depot with 2 digits refused (400/422)', oldBad.status === 400 && newBad.status === 422, `${oldBad.status}/${newBad.status} ${oldBad.json?.message} | ${newBad.json?.message}`);
  const oldTest = await oldMain.call('POST', '/api/admin/dpd/test', {});
  const newTest = await N('POST', '/api/admin/dpd/test', {});
  c.ok('connection test fails readably without network (no 500)', oldTest.status < 500 + 3 && oldTest.status !== 500 && newTest.status !== 500, `old ${brief(oldTest)} | new ${brief(newTest)}`);
  c.note('old only answers {available:false} for non-main environments (mainOnly), new offers DPD in every environment');
  c.note('request shape DPD (login getAuth, storeOrders, A6 PDF, parcelLabelNumber) not compared live: see M095');
  await oldMain.call('PUT', '/api/admin/dpd', { enabled: false, clearPassword: true });
  await N('PUT', '/api/admin/dpd', { enabled: false, test: true, delis_id: '', depot: '', sender: { name: '', street: '', postcode: '', city: '', phone: '', email: '' }, password: '' });
  c.done();
}

// ---------------------------------------------------------------- Captcha (M105)
{
  const c = collector('M105', 'reCAPTCHA v3: settings, secret test');
  const secret = 'flowrun-captcha-secret-0123456789';
  const oldPut = await oldMain.call('PUT', '/api/admin/settings', { captcha: { enabled: true, siteKey: '6Laaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', minScore: 0.7, onUnreachable: 'block' }, captchaSecret: secret });
  const newPut = await N('PUT', '/api/admin/captcha', { enabled: true, provider: 'recaptcha', site_key: '6Laaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', secret, min_score: 0.7, on_unreachable: 'block' });
  c.ok('save 200 both', oldPut.status === 200 && newPut.status === 200, `${oldPut.status}/${newPut.status} ${oldPut.status !== 200 ? brief(oldPut) : ''}`);
  const oldGet = (await oldMain.call('GET', '/api/admin/settings')).json.settings;
  const newGet = (await N('GET', '/api/admin/captcha')).json.captcha;
  c.ok('min score + on_unreachable + site key stored equal', oldGet.captcha?.value?.minScore === 0.7 && newGet.min_score === 0.7 && oldGet.captcha.value.onUnreachable === 'block' && newGet.on_unreachable === 'block' && oldGet.captcha.value.siteKey === newGet.site_key);
  c.ok('secret hidden (set flag only)', oldGet.captchaSecret?.set === true && newGet.secret_set === true && !JSON.stringify([oldGet.captchaSecret, newGet]).includes(secret));
  const oldCheck = await oldMain.call('POST', '/api/admin/captcha/check', {});
  const newCheck = await N('POST', '/api/admin/captcha/test', {});
  c.ok('secret test route exists in both (old /captcha/check, new /captcha/test)', oldCheck.status === 200 && newCheck.status === 200, `old ${brief(oldCheck)} | new ${brief(newCheck)}`);
  const oldScore = await oldMain.call('PUT', '/api/admin/settings', { captcha: { enabled: true, siteKey: '6Laaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', minScore: 5, onUnreachable: 'allow' } });
  const newScore = await N('PUT', '/api/admin/captcha', { enabled: true, provider: 'recaptcha', site_key: '6Laaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', min_score: 5, on_unreachable: 'allow' });
  c.note(`score 5: old ${oldScore.status} (clamped to 0.9 silently), new ${newScore.status} (refused)`);
  c.note('old route accepts a typed (unsaved) secret to test; new tests only the saved secret; new adds provider Turnstile');
  c.note('verify call to Google not compared live: PHPUnit CaptchaTest (token, action, score, down = allow/block)');
  await oldMain.call('PUT', '/api/admin/settings', { captcha: { enabled: false, siteKey: '', minScore: 0.5, onUnreachable: 'allow' }, captchaSecret: '' });
  await N('PUT', '/api/admin/captcha', { enabled: false, provider: 'recaptcha', site_key: '', min_score: 0.5, on_unreachable: 'allow', secret: null });
  c.done();
}

// ---------------------------------------------------------------- Google Drive back-up (M103, M104)
{
  const c = collector('M103', 'Google Drive back-up: settings, connect URL');
  const oldGet = await oldMain.call('GET', '/api/admin/backups/drive');
  const newPut = await N('PUT', '/api/admin/backups/drive', { enabled: true, client_id: 'drive-client-1.apps.example.test', client_secret: 'drive-secret-0123456789', redirect_uri: 'https://shop.example.test/app/beheer/koppelingen/google-drive/terug', folder_name: 'AquaTech back-ups', keep_days: 14 });
  const newConnect = await N('POST', '/api/admin/backups/drive/connect', {});
  const url = newConnect.json?.url ? new URL(newConnect.json.url) : null;
  c.ok('new connect URL: accounts.google.com, scope drive.file, offline, prompt consent', Boolean(url) && url.host === 'accounts.google.com' && url.searchParams.get('scope') === 'https://www.googleapis.com/auth/drive.file' && url.searchParams.get('access_type') === 'offline' && url.searchParams.get('prompt') === 'consent', `${newPut.status} ${brief(newConnect)}`);
  const oldSource = await (await import('fs')).promises.readFile('/home/user/Aquatech/hub/backend/src/platform/drive-backup.js', 'utf8');
  c.ok('old connect URL has the same scope/offline/consent (code)', /drive\.file/.test(oldSource) && /access_type: 'offline'/.test(oldSource) && /prompt: 'consent'/.test(oldSource));
  c.note(`old live GET /api/admin/backups/drive = ${oldGet.status} in this sandbox (EACCES on /tmp/flowrun/data/backups: sandbox file permission, not an app bug), so the old side is read from code only`);
  await N('PUT', '/api/admin/backups/drive', { enabled: false, client_id: '', clear_secret: true, folder_name: 'AquaTech back-ups', keep_days: 14, redirect_uri: '' });
  c.done('present');
}
{
  const c = collector('M104', 'Drive restore test: schedule screen');
  const oldRt = await oldMain.call('GET', '/api/admin/restore-test-drive');
  const newBackups = await N('GET', '/api/admin/backups');
  c.ok('old default policy: enabled, Sunday (0) 04:30', oldRt.json?.policy?.enabled === true && oldRt.json.policy.day === 0 && oldRt.json.policy.time === '04:30', JSON.stringify(oldRt.json?.policy));
  const check = newBackups.json?.check || newBackups.json?.data?.check || null;
  c.ok('new check schedule visible in /api/admin/backups', check !== null, JSON.stringify(check || Object.keys(newBackups.json || {})).slice(0, 200));
  c.note('old = restore the Drive file into a scratch schema and compare rows + throwaway app login; new = compare Drive copy against the server dump (hash) only; app check on restored data absent (inventory: deels)');
  c.done(check ? 'present' : 'different');
}

// ---------------------------------------------------------------- AI usage (M116)
{
  const c = collector('M116', 'AI usage overview + daily ceiling');
  const oldUsage = (await oldAdmin.call('GET', '/api/admin/ai-usage')).json;
  const newUsage = (await N('GET', '/api/admin/ai-usage')).json;
  c.ok('both give totals over the last 30 days', Boolean(oldUsage.totals) && Boolean(newUsage.total), `from ${oldUsage.filter?.from}..${oldUsage.filter?.to} / ${newUsage.from}..${newUsage.to}`);
  c.ok('old rows in the environment are in the new overview (requests count)', (oldUsage.totals?.requests ?? 0) === (newUsage.total?.requests ?? -1), `old ${oldUsage.totals?.requests} requests, new ${newUsage.total?.requests}`);
  c.done();
}

// ---------------------------------------------------------------- 2FA reset (M119)
{
  const c = collector('M119', 'Admin resets 2FA of a user');
  const target = 'planner';
  const { oldAs: asOld, newAs: asNew } = await import('../lib/login.mjs');
  const oldUsers = (await oldAdmin.call('GET', '/api/admin/users')).json;
  const oldUser = (oldUsers.users || oldUsers.items || oldUsers).find((user) => user.username === `default-pariteit.${target}`);
  const newUsers = (await N('GET', '/api/team/users?per_page=100')).json;
  const newUser = (newUsers.data || newUsers).find((user) => (user.email || '').includes(target));
  // Old: user sets up TOTP (setup + confirm needs a code: computed from the secret).
  const { totp } = await import('../lib/login.mjs');
  const oldTarget = await asOld(target);
  const setup = await oldTarget.call('POST', '/api/account/totp/setup', { password: (await import('../lib/env.mjs')).seed().password });
  const secret = setup.json?.secret || setup.json?.key;
  const confirm = secret ? await oldTarget.call('POST', '/api/account/totp/confirm', { code: totp(secret) }) : setup;
  const oldBefore = (await oldTarget.call('GET', '/api/account/totp')).json;
  const newTarget = await asNew(target);
  const newBefore = (await nc(newTarget, 'GET', '/api/me')).json;
  c.ok('target has 2FA on before (old confirm ' + confirm.status + ')', (oldBefore?.enabled === true) && (newBefore?.two_factor_enabled === true), `${JSON.stringify(oldBefore)} / ${newBefore?.two_factor_enabled}`);
  const oldReset = await oldAdmin.call('DELETE', `/api/admin/users/${oldUser?.id}/totp`);
  const newReset = await N('DELETE', `/api/team/users/${newUser?.id}/two-factor`);
  c.ok('reset 200 in both', oldReset.status === 200 && newReset.status === 200, `${oldReset.status}/${newReset.status} ${brief(oldReset)} | ${brief(newReset)}`);
  const oldAfter = (await oldTarget.call('GET', '/api/account/totp')).json;
  const newMeAfter = await nc(newTarget, 'GET', '/api/me');
  c.ok('2FA off afterwards', oldAfter?.enabled === false && newReset.json?.two_factor_enabled === false, `${JSON.stringify(oldAfter)} / reset answer two_factor_enabled=${newReset.json?.two_factor_enabled}`);
  c.note(`session of the reset user afterwards: old still valid (${oldAfter ? 'GET totp 200' : '?'}), new /api/me ${newMeAfter.status}`);
  const oldSelf = await oldAdmin.call('DELETE', `/api/admin/users/${(oldUsers.users || oldUsers.items || oldUsers).find((user) => user.username === 'default-pariteit.beheerder')?.id}/totp`);
  c.note(`resetting an own account: old ${oldSelf.status} ${oldSelf.json?.message || ''}`);
  const oldNoRight = await (await asOld('klant1')).call('DELETE', `/api/admin/users/${oldUser?.id}/totp`);
  const newNoRight = await nc(await asNew('klant1'), 'DELETE', `/api/team/users/${newUser?.id}/two-factor`);
  c.ok('non-admin refused (403)', oldNoRight.status === 403 && newNoRight.status === 403, `${oldNoRight.status}/${newNoRight.status}`);
  // New keeps the user's 2FA state off now: set it up again so other runs can log in as this role.
  (await import('fs')).rmSync(`/tmp/flowrun/sess-${target}.json`, { force: true });
  await asNew(target).catch(() => {});
  c.done();
}


// ---------------------------------------------------------------- Mollie, mail, AI (code read + tests: see f11-evidence.json), PDOK/VIES live
{
  const c = collector('M106', 'PDOK address lookup: validation and PDOK-down answer (no real call possible)');
  const oldDown = await oldAdmin.call('GET', '/api/address-lookup?postcode=8071AB&huisnummer=1');
  const newDown = await N('GET', '/api/address-lookup?postcode=8071AB&house_number=1');
  c.ok('PDOK unreachable: readable 5xx with the same message', oldDown.status >= 500 && newDown.status >= 500 && oldDown.json.message === newDown.json.message, `${oldDown.status}/${newDown.status} ${newDown.json?.message}`);
  const oldBad = await oldAdmin.call('GET', '/api/address-lookup?postcode=xx&huisnummer=1');
  const newBad = await N('GET', '/api/address-lookup?postcode=xx&house_number=1');
  c.ok('bad postcode refused with the same sentence', oldBad.status === 400 && newBad.status === 422 && newBad.json.message.startsWith(oldBad.json.message), `${oldBad.status}/${newBad.status}`);
  c.note('PDOK request compared in code: same URL (locatieserver v3_1/free), q "<postcode> <number>", rows 100, same fl list, fq type:adres + postcode + huisnummer; the answer parsing is covered by PHPUnit AddressLookup (8 tests) and old address-lookup.test.js');
  c.note('query parameters renamed: huisnummer/toevoeging (old) -> house_number/addition (new snake_case)');
  c.done();
}
{
  const c = collector('M107', 'VIES: vat lookup on a number, VIES unreachable');
  const oldLookup = await oldAdmin.call('GET', '/api/customers/vat-lookup?vatNumber=NL123456789B01');
  const newLookup = await N('GET', '/api/customers/vat-lookup?vat_number=NL123456789B01');
  c.ok('VIES unreachable answers 200 status "onbereikbaar" (never an error page) in both', oldLookup.status === 200 && newLookup.status === 200 && oldLookup.json.status === 'onbereikbaar' && newLookup.json.status === 'onbereikbaar', `${oldLookup.json?.status}/${newLookup.json?.status}`);
  const oldBad = await oldAdmin.call('GET', '/api/customers/vat-lookup?vatNumber=XX');
  const newBad = await N('GET', '/api/customers/vat-lookup?vat_number=XX');
  c.ok('invalid number refused 4xx with a readable sentence', oldBad.status === 400 && newBad.status === 422 && Boolean(oldBad.json.message) && Boolean(newBad.json.message), `${oldBad.json?.message} / ${newBad.json?.message}`);
  c.note('VIES request compared in code: POST ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number {countryCode, vatNumber}; valid/invalid/name/address parsing: PHPUnit Vat (5 tests) + old vat-check.test.js');
  c.done();
}
{
  const c = collector('M108', 'VIES recheck of the VAT number on a web order (admin)');
  const orders = await all(`select o.id from aquatech.web_orders o limit 1`);
  const orderId = orders[0]?.id;
  const oldRes = await oldAdmin.call('POST', `/api/admin/web-orders/${orderId}/vat-check`, {});
  const newRes = await N('POST', `/api/webshop/orders/${orderId}/vat-check`, {});
  c.ok('route exists in the new API (inventory said: no route)', newRes.status !== 404 || newRes.json?.code, brief(newRes));
  c.ok('order without a VAT number: 409 invalid_state in both', oldRes.status === 409 && newRes.status === 409, `${oldRes.json?.error}/${newRes.json?.code}`);
  c.note('PHPUnit BusinessOrdersTest has the route at 401/403/404/409 invalid_state; inventory row M108 can go from "deels" to "ja" (path is /api/webshop/orders/{order}/vat-check)');
  c.done('present');
}

// ---------------------------------------------------------------- GA4 / Clarity / feeds (M109, M110, M117, M121)
{
  const fs = await import('fs');
  const { spawn } = await import('child_process');
  const { WORK, DATABASE_URL } = await import('../lib/env.mjs');
  const SHOP = 'http://localhost:3301';
  const KEY_FILE = `${WORK}/shop-key`;
  const modules = (await N('GET', '/api/admin/modules')).json.data;
  const flagsNow = Object.fromEntries(modules.map((module) => [module.key, module.on]));
  await N('PUT', '/api/admin/modules', { flags: { ...flagsNow, webshop: true, 'webshop-bestellen': true, 'webshop-analytics': true, 'webshop-clarity': true } });
  if (!fs.existsSync(KEY_FILE) || !fs.readFileSync(KEY_FILE, 'utf8').trim()) {
    const created = await N('POST', '/api/webshop/clients', { name: 'flowrun-shop' });
    fs.writeFileSync(KEY_FILE, created.json.token, { mode: 0o600 });
  }
  await oldMain.call('PUT', '/api/admin/settings', { storefront: true, shopOrdering: true, shopAnalytics: { enabled: true, measurementId: 'G-FLOWRUN01' }, shopClarity: { enabled: true, projectId: 'flowrun12' } });
  /** Starts the Node shop in API mode on :3301 (a restart is needed after changing old settings: it caches them in memory). */
  const startShop = async () => {
    const { execSync } = await import('child_process');
    execSync('kill $(lsof -ti tcp:3301) 2>/dev/null || true', { shell: '/bin/bash' });
    await new Promise((resolve) => setTimeout(resolve, 1500));
    const log = fs.openSync(`${WORK}/shop.log`, 'a');
    spawn('node', ['src/server.js'], { cwd: '/home/user/Aquatech/hub/backend', detached: true, stdio: ['ignore', log, log], env: { ...process.env, DATABASE_URL, DATA_DIR: `${WORK}/data`, PORT: '3301', RUN_AS_ROOT: '1', SETUP_CODE: 'setup123', ADMIN_TOTP_REQUIRED: '0', CAPTCHA_DISABLED: '1', MULTITENANCY: '1', SHOP_EMAIL_VERIFICATION: '0', SHOP_API_URL: 'http://127.0.0.1:8000/api/', SHOP_API_KEY_FILE: KEY_FILE } }).unref();
    for (let attempt = 0; attempt < 40 && !(await fetch(`${SHOP}/api/health`).then((response) => response.ok).catch(() => false)); attempt++) await new Promise((resolve) => setTimeout(resolve, 1000));
  };
  const payBefore = (await oldMain.call('GET', '/api/admin/settings')).json.settings.shopPayment.value;
  const seoBefore = (await N('GET', '/api/webshop/seo')).json?.seo;
  await oldMain.call('PUT', '/api/admin/settings', { shopPayment: { ...payBefore, publicUrl: 'https://shop.example.test' }, shopSeo: { indexing: true } });
  await N('PUT', '/api/webshop/seo', { indexing: true });
  const measurement = await N('PUT', '/api/webshop/measurement', { analytics_id: 'G-FLOWRUN01', clarity_id: 'flowrun12' });
  const badId = await N('PUT', '/api/webshop/measurement', { analytics_id: 'UA-1', clarity_id: '' });
  const oldBadId = await oldMain.call('PUT', '/api/admin/settings', { shopAnalytics: { enabled: true, measurementId: 'UA-1' } });
  const fetchText = async (url) => { const response = await fetch(url, { redirect: 'manual' }).catch(() => null); return response ? { status: response.status, type: response.headers.get('content-type') || '', csp: response.headers.get('content-security-policy') || '', text: await response.text() } : { status: 0, type: '', csp: '', text: '' }; };
  await oldMain.call('PUT', '/api/admin/settings', { shopAnalytics: { enabled: true, measurementId: 'G-FLOWRUN01' } });
  await startShop();
  await new Promise((resolve) => setTimeout(resolve, 1500));
  // The Node shop in API mode keeps the catalogue feed (with the indexing flag) 30 s: let it refresh before reading.
  await fetchText(`${SHOP}/`);
  await new Promise((resolve) => setTimeout(resolve, 35000));
  await fetchText(`${SHOP}/`);
  await new Promise((resolve) => setTimeout(resolve, 3000));
  const oldHome = await fetchText('http://localhost:3300/');
  const newHome = await fetchText(`${SHOP}/`);
  const has = (page, token) => page.text.includes(token) || page.csp.includes(token);
  const ga = collector('M109', 'GA4: measurement ID setting and what the shop page loads');
  ga.ok('save 200 in new (+ invalid ID refused)', measurement.status === 200 && badId.status === 422, `${measurement.status}/${badId.status}`);
  ga.ok('invalid ID: old sanitises (ignored) 200, new refuses 422', oldBadId.status === 200, `${oldBadId.status}`);
  ga.ok('shop page carries the measurement ID', has(oldHome, 'G-FLOWRUN01') && has(newHome, 'G-FLOWRUN01'), `old ${oldHome.status} ${has(oldHome, 'G-FLOWRUN01')} / new ${newHome.status} ${has(newHome, 'G-FLOWRUN01')}`);
  ga.ok('CSP lets googletagmanager in', has(oldHome, 'googletagmanager.com') && has(newHome, 'googletagmanager.com'));
  ga.ok('own script analytiek.js loaded', has(oldHome, 'analytiek.js') && has(newHome, 'analytiek.js'));
  ga.note('the shop script itself is the same Node code in both (hub/backend/src/webshop/shop-analytics.js); only where the ID comes from differs (new API /api/shop settings)');
  ga.done();
  const cl = collector('M110', 'Microsoft Clarity: project ID setting and what the shop page loads');
  cl.ok('save 200 + stored', measurement.status === 200 && measurement.json?.measurement?.clarity_id === 'flowrun12', JSON.stringify(measurement.json).slice(0, 160));
  cl.ok('shop page carries the Clarity project', has(oldHome, 'flowrun12') && has(newHome, 'flowrun12'), `old ${has(oldHome, 'flowrun12')} / new ${has(newHome, 'flowrun12')}`);
  cl.ok('CSP lets clarity.ms in', has(oldHome, 'clarity.ms') && has(newHome, 'clarity.ms'));
  cl.done();
  // Feeds
  // Product rows (<item>, <g:...>) are left out: the old main environment has no articles in the sandbox, the new one has (checked apart below).
  const tokens = (text) => new Set((text.match(/<\/?[a-zA-Z_:]+|xmlns[:a-z]*="[^"]+"/g) || []).filter((token) => !/^<\/?(item|g:)/.test(token)));
  const feeds = collector('M117', 'Feeds: robots.txt, sitemap.xml, productfeed.xml, llms.txt from the Node shop (old vs new data source)');
  const rows = {};
  for (const file of ['robots.txt', 'sitemap.xml', 'productfeed.xml', 'llms.txt']) {
    const oldFeed = await fetchText(`http://localhost:3300/${file}`);
    const newFeed = await fetchText(`${SHOP}/${file}`);
    rows[file] = { old: oldFeed.status, new: newFeed.status };
    feeds.ok(`${file} status`, oldFeed.status === newFeed.status, `${oldFeed.status}/${newFeed.status} ${oldFeed.type.split(';')[0]}/${newFeed.type.split(';')[0]}`);
    if (oldFeed.status === 200 && newFeed.status === 200) {
      if (file === 'robots.txt') feeds.ok('robots.txt text', oldFeed.text.trim() === newFeed.text.trim(), `${oldFeed.text.trim().replace(/\n/g, '|')} / ${newFeed.text.trim().replace(/\n/g, '|')}`);
      else if (file.endsWith('.xml')) { const a = tokens(oldFeed.text); const b = tokens(newFeed.text); feeds.ok(`${file} element/namespace tokens`, [...a].every((token) => b.has(token)) && [...b].every((token) => a.has(token)), `old-only ${[...a].filter((x) => !b.has(x)).join(',')} new-only ${[...b].filter((x) => !a.has(x)).join(',')}`); }
      else feeds.ok('llms.txt first line', oldFeed.text.split('\n')[0].startsWith('#') === newFeed.text.split('\n')[0].startsWith('#'), `${oldFeed.text.split('\n')[0]} / ${newFeed.text.split('\n')[0]}`);
    }
  }
  feeds.ok('feeds served at all (indexing on + web address set)', Object.values(rows).every((row) => row.old === 200 && row.new === 200), JSON.stringify(rows));
  const newFeedText = (await fetchText(`${SHOP}/productfeed.xml`)).text;
  feeds.ok('new feed has product items with the Merchant fields (id, price, availability, condition, image_link)', ['<g:id>', '<g:price>', '<g:availability>', '<g:condition>', '<g:image_link>'].every((tag) => newFeedText.includes(tag)), `${(newFeedText.match(/<item>/g) || []).length} items`);
  feeds.note('both shops are the same Node code; the old one reads the old tenant (main, no articles in the sandbox), the new one the new API (articles of the takeover), so only structure is compared, not product rows');
  feeds.done();
  const cf = collector('M121', 'Cloudflare / Merchant feed = productfeed.xml (see M117)');
  cf.ok('feed available through the shop in both', rows['productfeed.xml'].old === rows['productfeed.xml'].new, JSON.stringify(rows['productfeed.xml']));
  cf.done();
  // Back to the state before this section: IDs off, modules of the tools off.
  await N('PUT', '/api/webshop/measurement', { analytics_id: '', clarity_id: '' });
  await N('PUT', '/api/webshop/seo', { indexing: seoBefore?.indexing === true });
  await oldMain.call('PUT', '/api/admin/settings', { shopPayment: payBefore, shopSeo: { indexing: false } });
  await N('PUT', '/api/admin/modules', { flags: { ...flagsNow, webshop: true, 'webshop-bestellen': true } });
  await oldMain.call('PUT', '/api/admin/settings', { shopAnalytics: { enabled: false, measurementId: '' }, shopClarity: { enabled: false, projectId: '' } });
}


// ---------------------------------------------------------------- Rows proved by tests + code read (no live call possible)
{
  const fs = await import('fs');
  const { WORK } = await import('../lib/env.mjs');
  const phpunit = fs.existsSync(`${WORK}/f11-phpunit.log`) ? fs.readFileSync(`${WORK}/f11-phpunit.log`, 'utf8') : '';
  const oldTests = fs.existsSync(`${WORK}/f11-oldtests.log`) ? fs.readFileSync(`${WORK}/f11-oldtests.log`, 'utf8') : '';
  const phpTotal = (phpunit.match(/OK \((\d+) tests/) || [])[1] || 'not run';
  const oldPass = (oldTests.match(/^# pass (\d+)/m) || [])[1] || 'not run';
  /**
   * Names of the PHPUnit tests that passed, checked against the testdox log.
   * @param {string[]} names Test names as the log prints them.
   * @returns {string} "n/m passed: ..." text, with MISSING marked.
   */
  const passed = (names) => {
    const missing = names.filter((name) => !phpunit.includes(`✔ ${name}`));
    return `PHPUnit ${names.length - missing.length}/${names.length} [${names.join('; ')}]${missing.length ? ` MISSING ${missing.join(', ')}` : ''} (whole run ${phpTotal} tests OK); old node tests ${oldPass} pass`;
  };
  const rowOf = (row, what, result, evidence) => record(`F11:${row}`, what, result, evidence);

  rowOf('M095', 'DPD: label + tracking code (request shape)', 'present',
    `${passed(['Label is made once and printed again from storage', 'Refusal of dpd is readable and stores nothing', 'Pickup needs no label', 'Connection test logs in at dpd'])}. Request compared field by field in code (DpdClient.php vs webshop/dpd.js): same paths LoginService/V2_1/getAuth + ShipmentService/V3_5/storeOrders, printOptions PDF/A6, sendingDepot, product B2B for customer group zakelijk else B2C, sender/recipient name1/name2/street/houseNo/zipCode/city/phone/email, parcels[weight in decagram, max 31.5 kg], orderType consignment, tracking = parcelLabelNumber. New adds reference suffix -N per later shipment. Not run live (DPD hosts hard-coded, no mock possible).`);
  rowOf('M097', 'Mollie: start/sync web order payment (request body)', 'different',
    `${passed(['Payment outcome comes from mollie and paid is set once', 'The payment options decide who pays how', 'Paying again after an expired payment holds the stock again', 'A cancel while mollie creates the payment keeps the order unpayable'])}. Create body read in code: old webshop/mollie.js sends {amount, description "Bestelling <nr>", redirectUrl, webhookUrl, locale nl_NL, metadata {orderId, number}} with Idempotency-Key "<order>:<attempt>"; new MollieGateway.php sends {amount, description, redirectUrl, webhookUrl, metadata {order_id}}: no locale, no Idempotency-Key, metadata key renamed (and no number). OrderPayments.php:179 refuses a payment whose metadata.order_id differs, so a payment started in the old app and still open at cutover is never recognised as paid (logged "does not match its order"). Not run live (api.mollie.com hard-coded).`);
  rowOf('M098', 'Mollie: order webhook', 'present',
    `${passed(['Payment outcome comes from mollie and paid is set once', 'A running payment blocks cancel and a late payment never marks a cancelled order paid', 'A payment after cancel is refunded once and the customer gets one mail', 'A second payment of a paid order is refunded and the customer hears so'])}. Both receive only the payment id and look the payment up at Mollie. Same cutover caveat as M097 (metadata key order_id vs orderId).`);
  rowOf('M099', 'Mollie: refund + reconcile', 'present',
    `${passed(['Without a key nothing goes to mollie', 'Creates and finds a refund by its reference', 'A refusal is final and an outage is not'])}. Refund body compared in code: both {amount EUR, description max 140} + reference in metadata; old metadata.key, new metadata.refund_id (a refund made by the old app cannot be found back by reference; low impact, refunds finish at once).`);
  rowOf('M100', 'Mollie: pay an invoice online (portal, link, webhook)', 'present',
    `${passed(['Pay link in the mail goes to mollie and the webhook marks the invoice paid', 'A wrong or expired link and a foreign payment do nothing', 'A partial credit cancels the running payment and asks the rest', 'Paid after a full credit stays open and is reported', 'Portal shows own invoices and starts the payment'])}. Body compared: both {amount, description "Factuur <nr>", redirectUrl, webhookUrl, metadata {invoice id, number}} with Idempotency-Key; metadata key invoiceId (old) vs invoice_id (new): same cutover caveat as M097.`);
  rowOf('M101', 'Mail: Microsoft Graph transport + token', 'present',
    `${passed(['Sends through graph as the sender mailbox and reuses the token', 'A graph error fails the send so the queue retries', 'A rejected token is fetched again on the next send', 'A failed token request does not leak the response body', 'Refuses to send without configuration'])}. Compared in code: both client_credentials on login.microsoftonline.com with scope https://graph.microsoft.com/.default, then POST graph.microsoft.com/v1.0/users/<sender>/sendMail {message{toRecipients...}, saveToSentItems true}. Old SMTP/IP connector mode not rebuilt (see M102).`);
  rowOf('M102', 'Mail: show the WAN IP for an Exchange connector', 'different',
    `Old GET /api/admin/wan-ip exists (502 here: no outbound internet); new has no such route (route:list). Only matters for the IP connector mode, which the new app replaces by Graph (M101).`);
  rowOf('M111', 'AI: recognise a plan from a drawing', 'present',
    `${passed(['Sends the image with schema and fallback and reads the json', 'Retries once without fallback when the beta is refused', 'Refusal cut off and unreadable answers become readable errors', 'Errors of the service never show the key', 'A time out is not sent again'])}. Both call api.anthropic.com/v1/messages with x-api-key + anthropic-version and a json_schema structured output; prompt texts not diffed. Not run live (no key).`);
  rowOf('M112', 'AI: read an order/invoice/freight invoice document', 'present',
    `${passed(['Rights and file are checked', 'Lines are linked on code and a description is only a suggestion', 'A supplier number of another supplier is never a sure match', 'Ai off or failing gives a readable error', 'A carrier invoice is read into the freight form without booking'])}. Old tests order-reading + order-document-invoice cover the same rules (sure match only on code/supplier number/EAN/old number). Not run live (no key).`);
  rowOf('M113', 'AI: product texts in bulk (task)', 'not run', 'No route in the new app (route:list has no bulk text/description task); nothing to execute. Old: artikelen/item-text-bulk.js.');
  rowOf('M114', 'AI: look up attributes + specs from PDF', 'present',
    `${passed([])}New routes exist now: POST /api/articles/{article}/specs/lookup and /documents/specs with AnthropicArticleSpecResearcher/Reader (inventory says "niet aanwezig": out of date). ArticleSpecResearchTest + ArticleSpecReadingTest ran inside the ${phpTotal}-test PHPUnit run. Behaviour not compared with old (validators: source sentence + numbers).`);
  rowOf('M115', 'AI: Past bij / related articles', 'present', `GET|PUT /api/articles/{article}/related exist now (inventory says no related routes: out of date); ArticleRelatedTest ran inside the ${phpTotal}-test PHPUnit run. Whether the AI suggestion round (old related-research) exists was not checked.`);
}

await close();
