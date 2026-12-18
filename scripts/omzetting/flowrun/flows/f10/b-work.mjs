// F10 section: work order mails (M020 appointment to the customer, M021 customer answer to the company, M022 service request).
const tokenOf = (mail) => (mail?.text.match(/#t=([A-Za-z0-9_-]+)/) || [])[1] || '';
/** Verdict helper: same when both apps mailed, recipients match and token recall >= 0.8. */
const judged = (mails, comparison) => mails.old.length > 0 && mails.fresh.length > 0 && comparison.recall >= 0.8 && comparison.attachmentTypesEqual !== false;
export const rows = {
  async M020({ oldHttp, newHttp }, h) {
    const workOrder = (await h.all("select id from aquatech.work_orders where tenant_id=$1 and number='WO-2026-0004'", [h.tenantId]))[0];
    const to = 'ontvanger-m020@voorbeeld.test';
    const draft = await newHttp.call('GET', `/api/workorders/${workOrder.id}/appointment-mail`);
    // Old: the browser proposes this text (werkorders/appointment.js openApptSend).
    const oldMessage = 'Beste Fam. de Vries (test),\n\nWij hebben de werkzaamheden (Onderhoud: Installatie winterklaar maken) ingepland op maandag 28 december 2026, 13:00-15:00.\n\nWilt u via de knop hieronder laten weten of dit moment u past? Komt het niet goed uit, dan kunt u daar ook een ander moment voorstellen.\n\nMet vriendelijke groet,\nAquaTech Service';
    const from = h.mark();
    const oldSent = await oldHttp.call('POST', `/api/workorders/${workOrder.id}/send`, { to, subject: 'Uw afspraak met AquaTech Service', message: oldMessage, url: 'http://localhost:3300/app/openbaar/afspraak.html' });
    const newSent = await newHttp.call('POST', `/api/workorders/${workOrder.id}/send`, { to, subject: draft.json.subject, message: draft.json.text });
    const mails = await h.settle(from);
    globalThis.apptTokens = { old: tokenOf(mails.old[0]), fresh: tokenOf(mails.fresh[0]) };
    const comparison = h.pairs(mails)[0] || {};
    h.verdict('M020', 'Appointment mail to customer (work order WO-2026-0004)', judged(mails, comparison) ? 'same' : 'different', `send ${oldSent.status}/${newSent.status}; ${h.brief(comparison)}; new default text: ${draft.json.text.slice(0, 160).replace(/\n/g, ' ')}`);
  },
  async M021({ oldHttp, newHttp }, h) {
    // A fresh work order (WO-2026-0004): the earlier link on WO-2026-0004 is already answered. First send the appointment, then answer by link.
    const workOrder = (await h.all("select id from aquatech.work_orders where tenant_id=$1 and number='WO-2026-0004'", [h.tenantId]))[0];
    const to = 'ontvanger-m021@voorbeeld.test';
    const sendFrom = h.mark();
    await oldHttp.call('POST', `/api/workorders/${workOrder.id}/send`, { to, subject: 'Uw afspraak', message: 'Beste klant,\n\nUw afspraak staat gepland.', url: 'http://localhost:3300/app/openbaar/afspraak.html' });
    await newHttp.call('POST', `/api/workorders/${workOrder.id}/send`, { to, subject: 'Uw afspraak', message: 'Beste klant,\n\nUw afspraak staat gepland.' });
    const sent = await h.settle(sendFrom);
    const tokens = { old: tokenOf(sent.old[0]), fresh: tokenOf(sent.fresh[0]) };
    if (!tokens.old || !tokens.fresh) return h.verdict('M021', 'Appointment answered: notice to company', 'not run', `no link token in the appointment mails: ${JSON.stringify(tokens)}`);
    const from = h.mark();
    const oldAnswer = await fetch('http://localhost:3302/app/api/public/appointment/respond', { method: 'POST', headers: { 'content-type': 'application/json', 'x-afspraak-token': tokens.old, origin: 'http://localhost:3302', 'sec-fetch-site': 'same-origin' }, body: JSON.stringify({ answer: 'ander_moment', name: 'Fam. de Vries', reason: 'Woensdag past beter' }) });
    const newAnswer = await fetch('http://127.0.0.1:8000/api/public/appointment/respond', { method: 'POST', headers: { 'content-type': 'application/json', accept: 'application/json', 'x-afspraak-token': tokens.fresh }, body: JSON.stringify({ answer: 'ander_moment', name: 'Fam. de Vries', reason: 'Woensdag past beter' }) });
    const mails = await h.settle(from);
    const comparison = h.pairs(mails)[0] || {};
    h.verdict('M021', 'Customer asks other moment by link: notice to company', judged(mails, comparison) ? 'same' : 'different', `respond ${oldAnswer.status}/${newAnswer.status}; ${h.brief(comparison)}`);
  },
  async M022({ oldHttp, newHttp }, h) {
    const oldCustomer = await h.old3302('klant1');
    const newCustomer = await h.newAs('klant1');
    const body = { kind: 'storing', urgent: false, subject: 'Sproeier achter in de tuin spuit niet', description: 'Sinds gisteren komt er geen water meer uit de sproeier bij het terras.', phone: '0612345678', email: 'default-pariteit.klant1@voorbeeld.test' };
    const from = h.mark();
    const oldCreated = await oldCustomer.call('POST', '/api/portal/requests', body);
    const newCreated = await newCustomer.call('POST', '/api/portal/requests', body);
    const notice = await h.settle(from, 1);
    const noticeComparison = h.pairs(notice)[0] || {};
    const replyFrom = h.mark();
    const reply = { status: 'in_behandeling', reply: 'Wij komen donderdag langs om de sproeier te controleren.' };
    const oldReply = await oldHttp.call('PUT', `/api/service-requests/${oldCreated.json?.id}`, reply);
    const newReply = await newHttp.call('PUT', `/api/service-requests/${newCreated.json?.id}`, reply);
    const answer = await h.settle(replyFrom, 1);
    const answerComparison = h.pairs(answer)[0] || {};
    const ok = notice.old.length && notice.fresh.length && noticeComparison.recall >= 0.8 && answer.old.length && answer.fresh.length && answerComparison.recall >= 0.8;
    h.verdict('M022', 'Service request: notice to company on create + reaction to customer on reply', ok ? 'same' : 'different', `create ${oldCreated.status}/${newCreated.status}; notice ${h.brief(noticeComparison)}; reply ${oldReply.status}/${newReply.status}; reaction ${h.brief(answerComparison)}`);
  },
};
