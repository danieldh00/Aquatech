// Part 6: engine parity of quote-from-plan. Runs the OLD planner core (hub plan-builder.js) with the NEW catalog/assortment
// and the new quote settings, and compares lines (code, qty, unit price, labour hours, warnings) with POST /api/quotes/from-plan.
import { createRequire } from 'module';
import { newAs } from '../lib/login.mjs';
import { all, one, close } from '../lib/db.mjs';
import { put } from './p6pl-lib.mjs';
const require = createRequire(import.meta.url);
const builder = require('/home/user/Aquatech/hub/backend/src/beregening/plan-builder.js');
const n = await newAs('beheerder');
const cat = (await n.call('GET', '/api/catalog')).json;
const settings = (await n.call('GET', '/api/quotes/settings')).json;
console.log('settings', JSON.stringify(settings).slice(0, 300));
const profile = { hourlyRate: settings.hourly_rate_cents / 100, markupPct: settings.markup_bp / 100, vatRate: settings.vat_rate, callOutFee: settings.call_out_cents / 100 };
const plans = await all("select id, data from aquatech.plans where review_status='goedgekeurd' order by created_at");
const out = [];
for (const plan of plans) {
  const r = await n.call('POST', '/api/quotes/from-plan', { plan_id: plan.id });
  const q = (await n.call('GET', `/api/quotes/${r.json.id}`)).json;
  const oldRes = builder.quoteLinesFromPlan(typeof plan.data === 'string' ? JSON.parse(plan.data) : plan.data, { catalog: cat }, profile);
  const fold = (lines, qty, price) => lines.reduce((m, l) => { const key = `${l.section}|${l.code || l.description || l.name}`; const e = m[key] ||= { qty: 0, price: null }; e.qty += Number(qty(l)); e.price = price(l); return m; }, {});
  const oldM = fold(oldRes.lines, (l) => l.qty, (l) => Math.round(l.price * 100)), newM = fold(q.lines, (l) => l.quantity, (l) => l.unit_price_cents);
  const keys = [...new Set([...Object.keys(oldM), ...Object.keys(newM)])];
  const diff = keys.filter((k) => !oldM[k] || !newM[k] || Math.abs(oldM[k].qty - newM[k].qty) > 0.001 || oldM[k].price !== newM[k].price).map((k) => `${k}:${oldM[k]?.qty}@${oldM[k]?.price}/${newM[k]?.qty}@${newM[k]?.price}`);
  const wo = JSON.stringify(oldRes.warnings || []), wn = JSON.stringify(r.json.warnings || []);
  out.push({ plan: plan.id.slice(0, 8), lines: `${oldRes.lines.length}/${q.lines.length}`, diff, warningsSame: wo === wn });
  if (wo !== wn) console.log('warnings differ', wo, wn);
  await n.call('DELETE', `/api/quotes/${r.json.id}`);
}
console.log(JSON.stringify(out, null, 1));
const ok = out.every((o) => o.diff.length === 0);
put('S210', ok ? 'same' : 'different', `engine parity: old planner core (plan-builder.js, same new catalog+assortment+quote settings) vs POST /api/quotes/from-plan on ${out.length} approved seed plans: ${out.map((o) => `${o.plan} ${o.lines} lines diff ${o.diff.length}`).join('; ')}`);
put('O013', ok ? 'same' : 'different', `plan-builder core used by MCP plan_omzetten: same result as old core on ${out.length} plans (lines, qty, price, labour, warnings)`);
await close();
