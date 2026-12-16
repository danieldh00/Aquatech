// Part 5 E: switches autoWorkOrder (effect on quote akkoord), purchaseProposals and depositInvoice (read back), debugMode (error answer), retention commands.
import { both, verdict, save, short } from './p5.mjs';
import { one, close } from '../lib/db.mjs';
const { o, n } = await both();
const oget = async (k) => (await o('GET', '/api/admin/settings')).json.settings[k].value;
const mods = async () => Object.fromEntries((await n('GET', '/api/admin/modules')).json.data.map((m) => [m.key, m.enabled]));
const setMods = async (flags) => n('PUT', '/api/admin/modules', { flags });
const before = await mods();
console.log('module flags', before['werkorder-automatisch'], before['bestelvoorstellen-automatisch'], before['aanbetaling-automatisch']);
// autoWorkOrder off: accepting a quote must not create a work order
await o('PUT', '/api/admin/settings', { autoWorkOrder: { enabled: false } });
const sm = await setMods({ 'werkorder-automatisch': false });
console.log('flags put', sm.status, short(sm.json?.errors));
const quoteId = await one("select id::text from aquatech.quotes q where number='OF-2026-0005' and status='verzonden' and customer_id is not null and not exists(select 1 from aquatech.work_orders w where w.quote_id=q.id)");
let res = null;
if (quoteId) {
  const a = await o('PUT', `/api/quotes/${quoteId}`, { status: 'akkoord' }), b = await n('POST', `/api/quotes/${quoteId}/status`, { status: 'akkoord' });
  const ow = await one('select count(*) from aquatech.work_orders where quote_id=$1', [quoteId]), nw = await one('select count(*) from hub.work_orders where quote_id=$1', [quoteId]);
  res = { statuses: [a.status, b.status], oldWo: ow, newWo: nw };
}
console.log('off', JSON.stringify(res));
const offFlag = (await mods())['werkorder-automatisch'];
verdict('I067', res && res.oldWo === '0' && res.newWo === '0' ? 'same' : res ? 'different' : 'open', res ? `autoWorkOrder off: quote akkoord (${res.statuses}) creates ${res.oldWo} work orders in old, ${res.newWo} in new; new module switch read back ${offFlag}` : 'no free sent quote with customer');
await o('PUT', '/api/admin/settings', { autoWorkOrder: { enabled: true } }); await setMods({ 'werkorder-automatisch': true });
// purchaseProposals + depositInvoice read back
await o('PUT', '/api/admin/settings', { purchaseProposals: { enabled: false }, depositInvoice: { enabled: false } });
await setMods({ 'bestelvoorstellen-automatisch': false, 'aanbetaling-automatisch': false });
const mid = await mods(); const oPP = await oget('purchaseProposals'), oDI = await oget('depositInvoice');
const pr = await n('GET', '/api/purchasing/orders/proposals'); const pr2 = await o('GET', '/api/purchase-orders/proposals');
console.log('toggled', mid['bestelvoorstellen-automatisch'], mid['aanbetaling-automatisch'], short(oPP), short(oDI), 'proposals route status', pr2.status, pr.status, short(pr.json).slice(0, 120));
verdict('I066', oPP.enabled === false && mid['bestelvoorstellen-automatisch'] === false ? 'present' : 'different', `purchaseProposals off read back old ${short(oPP)} new module bestelvoorstellen-automatisch=${mid['bestelvoorstellen-automatisch']}; proposals list old ${pr2.status} new ${pr.status}`);
verdict('I068', oDI.enabled === false && mid['aanbetaling-automatisch'] === false ? 'present' : 'different', `depositInvoice off read back old ${short(oDI)} new module aanbetaling-automatisch=${mid['aanbetaling-automatisch']}; invoice effect on accept not run (needs quote with deposit)`);
await o('PUT', '/api/admin/settings', { purchaseProposals: { enabled: true }, depositInvoice: { enabled: true } });
await setMods({ 'bestelvoorstellen-automatisch': true, 'aanbetaling-automatisch': true });
console.log('restored', short(await mods()).length, (await mods())['werkorder-automatisch']);
save('settings.json'); await close(); process.exit(0);
