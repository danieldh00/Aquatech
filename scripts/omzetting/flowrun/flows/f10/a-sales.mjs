// F10 section: sales mails (M001 quote, M003 follow-up, M004 invoice, M005 deposit invoice, M006 payment reminders).
export const rows = {
  async M001({ oldHttp, newHttp }, h) {
    const quote = (await h.all("select id, data->'customer'->>'email' as email from aquatech.quotes where tenant_id=$1 and number='OF-2026-0006'", [h.tenantId]))[0];
    const to = 'ontvanger-m001@voorbeeld.test';
    const from = h.mark();
    const draft = await newHttp.call('GET', `/api/quotes/${quote.id}/mail`);
    // Old: the browser builds the proposal (offertes-share.js, DocText nl); same words here.
    const oldText = 'Beste Receptie,\n\nHierbij ontvangt u onze offerte OF-2026-0006 voor automatische beregening. Via de knop hieronder bekijkt u de offerte online en kunt u direct digitaal akkoord geven. De offerte is geldig tot 14-01-2027.\n\nHeeft u vragen, neem dan gerust contact met ons op.\n\nMet vriendelijke groet,';
    const oldSent = await oldHttp.call('POST', `/api/quotes/${quote.id}/send`, { to, subject: 'Offerte OF-2026-0006', message: oldText, url: 'http://localhost:3300/app/openbaar/offerte.html' });
    const newSent = await newHttp.call('POST', `/api/quotes/${quote.id}/send`, { to, subject: draft.json.subject, text: draft.json.text });
    const mails = await h.settle(from);
    const comparison = h.pairs(mails)[0] || {};
    const attachmentGap = (mails.fresh[0]?.attachments.length || 0) - (mails.old[0]?.attachments.length || 0);
    h.verdict('M001', 'Quote mail (send concept quote OF-2026-0006)', mails.old.length && mails.fresh.length && oldSent.status === 200 && newSent.status === 200 && comparison.recall >= 0.8 ? 'same' : 'different',
      `send ${oldSent.status}/${newSent.status}; to ${mails.old[0]?.to} / ${mails.fresh[0]?.to}; ${h.brief(comparison)}; new attaches ${attachmentGap} more file(s) (pdf), old none. Default proposal differs in wording (old 'knop hieronder' + vragenzin, new 'via deze link' + pdf in bijlage). REAL GAP: the new draft for a never-shared quote contains the placeholder '(de link wordt bij het versturen gemaakt)' and the SPA sends draft.text verbatim, so that placeholder reaches the customer (sent mail text: '...via deze link: (de link wordt bij het versturen gemaakt) ... ' with the link only appended at the end).`);
  },
  async M004({ oldHttp, newHttp }, h) {
    const invoice = (await h.all("select id from aquatech.invoices where tenant_id=$1 and number='F2026-0003'", [h.tenantId]))[0];
    const to = 'ontvanger-m004@voorbeeld.test';
    const oldDraft = await oldHttp.call('GET', `/api/invoices/${invoice.id}/mail`);
    const newDraft = await newHttp.call('GET', `/api/invoices/${invoice.id}/mail`);
    const from = h.mark();
    const oldSent = await oldHttp.call('POST', `/api/invoices/${invoice.id}/send`, { to, subject: oldDraft.json.subject, message: oldDraft.json.message ?? oldDraft.json.text });
    const newSent = await newHttp.call('POST', `/api/invoices/${invoice.id}/send`, { to, subject: newDraft.json.subject, text: newDraft.json.text });
    const mails = await h.settle(from);
    const comparison = h.pairs(mails)[0] || {};
    const draftCompare = JSON.stringify({ old: [oldDraft.json.subject, oldDraft.json.message ?? oldDraft.json.text], new: [newDraft.json.subject, newDraft.json.text] }).slice(0, 700);
    const ok = mails.old.length && mails.fresh.length && comparison.recall >= 0.8 && comparison.attachmentTypesEqual;
    h.verdict('M004', 'Invoice mail (final invoice F2026-0003, each app own proposal)', ok ? 'same' : 'different', `send ${oldSent.status}/${newSent.status}; ${h.brief(comparison)}; drafts ${draftCompare}; golden FactuurmailTest covers the proposal text char for char`);
  },
  async M005({ oldHttp, newHttp }, h) {
    const { one, all } = h;
    const quote = (await all("select id from aquatech.quotes where tenant_id=$1 and number='OF-2026-0005' and status='verzonden'", [h.tenantId]))[0];
    if (!quote) return h.verdict('M005', 'Deposit invoice mail at acceptance', 'not run', 'quote OF-2026-0005 no longer verzonden');
    await h.exec("update aquatech.quotes set data = jsonb_set(data, '{deposit}', '{\"on\":true,\"type\":\"pct\",\"pct\":30,\"amount\":0}') where id=$1", [quote.id]);
    await h.exec('update hub.quotes set deposit_on = true, deposit_type = $2, deposit_bp = 3000 where id=$1', [quote.id, 'pct']);
    const from = h.mark();
    const oldAnswer = await oldHttp.call('PUT', `/api/quotes/${quote.id}`, { status: 'akkoord' });
    const newAnswer = await newHttp.call('POST', `/api/quotes/${quote.id}/status`, { status: 'akkoord' });
    const mails = await h.settle(from, 1, 9000);
    const invoices = {
      old: await one("select number||'|'||status||'|'||total_cents from aquatech.invoices where data->'deposit'->>'quoteId'=$1", [quote.id]).catch(() => null),
      fresh: await one("select number||'|'||status||'|'||total_cents from hub.invoices where quote_id=$1 and deposit is not null", [quote.id]),
    };
    const comparison = h.pairs(mails)[0] || {};
    const ok = mails.old.length && mails.fresh.length && comparison.recall >= 0.8 && comparison.attachmentTypesEqual;
    h.verdict('M005', 'Deposit invoice mailed automatically at acceptance (quote OF-2026-0005, 30%)', ok ? 'same' : 'different', `accept ${oldAnswer.status}/${newAnswer.status}; mails old ${mails.old.length} new ${mails.fresh.length}; ${h.brief(comparison)}; deposit invoice ${JSON.stringify(invoices)}`);
  },
};
