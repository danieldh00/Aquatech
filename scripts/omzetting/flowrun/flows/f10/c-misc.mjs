// F10 section: news (M024), drawing submission (M025), purchase order (M026), monitoring test (M027), mail server test (M028),
// mail layout test (M029), staff invite (M018) and security change mail (M019).
const judged = (mails, comparison) => mails.old.length > 0 && mails.fresh.length > 0 && comparison.recall >= 0.8 && comparison.attachmentTypesEqual !== false;
const toList = (mails) => [...new Set(mails.map((mail) => mail.to))].sort();
export const rows = {
  async M024({ oldHttp, newHttp }, h) {
    const from = h.mark();
    const body = { title: 'Nieuwe werkwijze winterklaar maken', body: 'Vanaf januari maken wij de beregening winterklaar met de nieuwe checklist.\n\nVragen? Vraag het gerust.', audience: 'medewerkers', pinned: false, mail: true };
    const oldPosted = await oldHttp.call('POST', '/api/news', body);
    const newPosted = await newHttp.call('POST', '/api/news', body);
    const mails = await h.settle(from, 1, 9000);
    const comparison = h.pairs(mails)[0] || {};
    const recipients = { old: toList(mails.old), fresh: toList(mails.fresh) };
    const sameRecipients = JSON.stringify(recipients.old) === JSON.stringify(recipients.fresh);
    h.verdict('M024', 'News message mailed to colleagues (audience medewerkers)', judged(mails, comparison) && sameRecipients ? 'same' : 'different', `post ${oldPosted.status}/${newPosted.status}; mails old ${mails.old.length} new ${mails.fresh.length}; recipients ${JSON.stringify(recipients)}; ${h.brief(comparison)}`);
  },
  async M025({ oldHttp, newHttp }, h) {
    await oldHttp.call('PUT', '/api/admin/settings', { drawingRequests: true });
    const modules = await newHttp.call('GET', '/api/admin/modules');
    await newHttp.call('PUT', '/api/admin/modules', { flags: { ...Object.fromEntries(modules.json.data.map((module) => [module.key, module.on])), beregening: true, 'tekening-indienen': true } });
    const submission = { name: 'Test Indiener', email: 'indiener@voorbeeld.test', phone: '06 12345678', address: 'Teststraat 1', question: 'Graag advies.', consent: true, form_ms: 6000, data: { meta: { name: 'Mijn tuin' }, areas: [{ id: 'a1', type: 'lawn', name: 'Gazon', pts: [{ x: 0, y: 0 }, { x: 10, y: 0 }, { x: 10, y: 5 }] }] } };
    const from = h.mark();
    const oldPosted = await fetch('http://localhost:3302/app/api/public/drawing', { method: 'POST', headers: { 'content-type': 'application/json', origin: 'http://localhost:3302', 'sec-fetch-site': 'same-origin' }, body: JSON.stringify({ ...submission, org: 'default-pariteit' }) });
    const newPosted = await fetch('http://127.0.0.1:8000/api/public/drawing', { method: 'POST', headers: { 'content-type': 'application/json', accept: 'application/json' }, body: JSON.stringify(submission) });
    const mails = await h.settle(from, 1, 9000);
    const comparison = h.pairs(mails)[0] || {};
    h.verdict('M025', 'Drawing submission: notice to company', judged(mails, comparison) ? 'same' : 'different', `post ${oldPosted.status}/${newPosted.status} (${(await newPosted.text()).slice(0, 80)}); mails ${mails.old.length}/${mails.fresh.length}; ${h.brief(comparison)}`);
  },
  async M026({ oldHttp, newHttp }, h) {
    const order = (await h.all("select id from aquatech.purchase_orders where tenant_id=$1 and number='IO2026-0002'", [h.tenantId]))[0];
    const from = h.mark();
    const oldSent = await oldHttp.call('POST', `/api/purchase-orders/${order.id}/send`, { resend: true });
    const newSent = await newHttp.call('POST', `/api/purchasing/orders/${order.id}/send`, { resend: true });
    const mails = await h.settle(from);
    const comparison = h.pairs(mails)[0] || {};
    h.verdict('M026', 'Purchase order mailed to supplier (IO2026-0002, PDF)', judged(mails, comparison) ? 'same' : 'different', `send ${oldSent.status}/${newSent.status} ${oldSent.status > 299 ? oldSent.buf.toString().slice(0, 120) : ''} ${newSent.status > 299 ? newSent.buf.toString().slice(0, 120) : ''}; ${h.brief(comparison)}`);
  },
  async M027({ oldHttp, newHttp }, h) {
    await oldHttp.call('PUT', '/api/admin/monitoring/config', { recipients: ['beheer@voorbeeld.test'], enabled: true });
    await newHttp.call('PUT', '/api/admin/monitoring/config', { enabled: true, recipients: ['beheer@voorbeeld.test'], webhook_url: '', heartbeat_url: '', notify_recovery: true, reminder_hours: 24, muted: [], thresholds: {} });
    const from = h.mark();
    const oldTest = await oldHttp.call('POST', '/api/admin/monitoring/test', {});
    const newTest = await newHttp.call('POST', '/api/admin/monitoring/test', {});
    const mails = await h.settle(from, 1, 8000);
    const comparison = h.pairs(mails)[0] || {};
    h.verdict('M027', 'Monitoring test notification (mail part)', judged(mails, comparison) ? 'same' : 'different', `test ${oldTest.status}/${newTest.status} ${oldTest.buf.toString().slice(0, 100)} | ${newTest.buf.toString().slice(0, 100)}; mails ${mails.old.length}/${mails.fresh.length}; ${h.brief(comparison)}`);
  },
  async M028({ oldHttp, newHttp }, h) {
    const to = 'ontvanger-m028@voorbeeld.test';
    const from = h.mark();
    const oldTest = await oldHttp.call('POST', '/api/admin/mail/test', { to });
    const newTest = await newHttp.call('POST', '/api/admin/mail/test', { to });
    const mails = await h.settle(from);
    const comparison = h.pairs(mails)[0] || {};
    h.verdict('M028', 'Mail server test mail (admin)', judged(mails, comparison) ? 'same' : 'different', `test ${oldTest.status}/${newTest.status}; ${h.brief(comparison)}`);
  },
  async M029({ oldHttp, newHttp }, h) {
    const oldLayout = (await oldHttp.call('GET', '/api/admin/mail-layout')).json.layout;
    const newLayout = (await newHttp.call('GET', '/api/admin/mail-layout')).json.data;
    const from = h.mark();
    const oldTest = await oldHttp.call('POST', '/api/admin/mail-layout/test', { layout: oldLayout });
    const newTest = await newHttp.call('POST', '/api/admin/mail-layout/test', newLayout);
    const mails = await h.settle(from);
    const comparison = h.pairs(mails)[0] || {};
    h.verdict('M029', 'Mail layout test mail (to the admin)', judged(mails, comparison) ? 'same' : 'different', `test ${oldTest.status}/${newTest.status} ${oldTest.status > 299 ? oldTest.buf.toString().slice(0, 100) : ''} ${newTest.status > 299 ? newTest.buf.toString().slice(0, 100) : ''}; ${h.brief(comparison)}`);
  },
  async M018({ newHttp }, h) {
    const users = await newHttp.call('GET', '/api/team/users');
    const planner = (users.json?.data || users.json || []).find?.((user) => String(user.email || '').includes('planner'));
    if (!planner) return h.verdict('M018', 'Staff invite mail', 'not run', 'no planner user found in new app');
    const from = h.mark();
    const invited = await newHttp.call('POST', `/api/team/users/${planner.id}/invite`, {});
    const mails = await h.settle(from, 1, 6000);
    h.verdict('M018', 'Staff invite mail (new only): old app has no staff invite mail (staff get a temporary password from the admin; only customers are invited, see M017)', mails.fresh.length ? 'present' : 'different', `invite ${invited.status}; new mail: ${mails.fresh[0]?.subject} to ${mails.fresh[0]?.to}: ${(mails.fresh[0]?.text || '').slice(0, 200)}`);
  },
};
