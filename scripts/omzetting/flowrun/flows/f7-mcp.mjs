// F7: AI connection (MCP) on both apps. OAuth 2.1 (register, consent, PKCE code, token, refresh, revoke) and every MCP
// tool with the same arguments: read tools compared by value recall, write tools by their effect in the database.
// The AI connection is switched on in both apps first (old setting aiConnector, new module ai-koppeling). Sandbox only.
import { oldAs, newAs } from '../lib/login.mjs';
import { oldToken, newToken, rpc, OLD_MCP, NEW_MCP } from '../lib/mcp.mjs';
import { valueSet } from '../lib/compare.mjs';
import { one, close } from '../lib/db.mjs';
import { OLD_BASE, NEW_BASE } from '../lib/env.mjs';
import { record } from './record.mjs';

const ROLE = 'installateur2';

/**
 * The tool answer as data: MCP returns text content; most tools put JSON in it.
 * @param {object} response JSON-RPC answer.
 * @returns {{ error: boolean, data: any, text: string }} Parsed result.
 */
function resultOf(response) {
  const result = response.json?.result;
  const text = (result?.content || []).map((part) => part.text || '').join('\n') || JSON.stringify(response.json?.error || {});
  let data = text;
  try { data = JSON.parse(text); } catch { /* plain text */ }
  return { error: Boolean(result?.isError || response.json?.error), data, text };
}

/**
 * Value recall of the old answer in the new one (same metric as the GET compare).
 * @param {any} oldData Old answer.
 * @param {any} newData New answer.
 * @returns {number} Share 0..1.
 */
function recall(oldData, newData) {
  const oldValues = valueSet(oldData, false);
  const newValues = valueSet(newData, true);
  if (!oldValues.size) return 1;
  return [...oldValues].filter((value) => newValues.has(value)).length / oldValues.size;
}

// Switch the connection on in both apps.
const oldAdmin = await oldAs('beheerder');
await oldAdmin.call('PUT', '/api/admin/settings', { aiConnector: true });
const newAdmin = await newAs('beheerder');
const modules = await newAdmin.call('GET', '/api/admin/modules');
await newAdmin.call('PUT', '/api/admin/modules', { flags: { ...Object.fromEntries(modules.json.data.map((module) => [module.key, module.on])), 'ai-koppeling': true } });

const oldConnection = await oldToken(ROLE);
const newConnection = await newToken(ROLE);
const oauthSteps = `old ${JSON.stringify(oldConnection.steps)} new ${JSON.stringify(newConnection.steps)}`;
const oauthOk = oldConnection.token && newConnection.token && oldConnection.scope === newConnection.scope;
record('F7a', 'OAuth: metadata, register, authorize + consent, token (PKCE)', oauthOk ? 'same' : 'different', `${oauthSteps}; scopes equal: ${oldConnection.scope === newConnection.scope}`);

/**
 * Calls one MCP tool.
 * @param {string} url MCP address.
 * @param {string} token Bearer token.
 * @param {string} name Tool name.
 * @param {object} args Tool arguments.
 * @returns {Promise<object>} Parsed tool result.
 */
const call = async (url, token, name, args) => resultOf(await rpc(url, token, 'tools/call', { name, arguments: args }));
const oldList = (await rpc(OLD_MCP, oldConnection.token, 'tools/list')).json.result.tools;
const newList = (await rpc(NEW_MCP, newConnection.token, 'tools/list')).json.result.tools;
/**
 * Names and parameter names of a tool list, sorted, to compare two lists.
 * @param {Array<object>} tools Tools of tools/list.
 * @returns {string} Signature.
 */
const signature = (tools) => tools.map((tool) => `${tool.name}(${Object.keys(tool.inputSchema?.properties || {}).sort().join(',')})`).sort().join(' ');
record('F7b', 'MCP tools/list: names and parameters', signature(oldList) === signature(newList) ? 'same' : 'different', `${oldList.length} old / ${newList.length} new tools`);

// Test records (same ids and numbers in both apps after the takeover).
const customerId = await one("select id from aquatech.users where role = 'klant' and email is not null order by created_at limit 1");
const customerName = (await one('select display_name from aquatech.users where id = $1', [customerId])).split(' ').at(-2);
const articleCode = await one('select code from aquatech.stock_items where is_group = 0 and archived = 0 and sale_price > 0 order by code limit 1');
const articleWord = (await one('select name from aquatech.stock_items where code = $1', [articleCode])).split(' ')[0];
const quoteNumber = await one("select number from aquatech.quotes where status <> 'concept' order by created_at limit 1");
const workOrderNumber = await one("select number from aquatech.work_orders where status in ('gepland','bezig','open') order by created_at limit 1");
const invoiceNumber = await one("select number from aquatech.invoices where number is not null and number <> '' order by created_at limit 1");
const today = new Date().toISOString().slice(0, 10);
const square = [{ x: 0, y: 0 }, { x: 10, y: 0 }, { x: 10, y: 8 }, { x: 0, y: 8 }];

const reads = [
  ['M122', 'zoek_klant', { zoekterm: customerName }],
  ['M124', 'zoek_artikelen', { zoekterm: articleWord, maxResultaten: 10 }],
  ['M125', 'klant_details', { klantId: customerId }],
  ['M126', 'prijs_voor_klant', { klantId: customerId, artikelen: [{ artikelcode: articleCode, aantal: 3 }] }],
  ['M127', 'status_opvragen', { soort: 'offerte', nummer: quoteNumber }],
  ['M127', 'status_opvragen', { soort: 'werkorder', nummer: workOrderNumber }],
  ['M127', 'status_opvragen', { soort: 'factuur', nummer: invoiceNumber }],
  ['M136', 'maak_rapport_excel', { soort: 'voorraadlijst' }],
  ['M136', 'maak_rapport_excel', { soort: 'urenstaat', van: '2026-01-01', tot: today }],
];
for (const [id, name, args] of reads) {
  const [oldResult, newResult] = [await call(OLD_MCP, oldConnection.token, name, args), await call(NEW_MCP, newConnection.token, name, args)];
  const share = recall(oldResult.data, newResult.data);
  const same = oldResult.error === newResult.error && (oldResult.error || share >= 0.8);
  record(`F7:${id}`, `MCP ${name} ${JSON.stringify(args).slice(0, 80)}`, same ? 'same' : 'different',
    `error old/new ${oldResult.error}/${newResult.error}; recall ${(share * 100).toFixed(0)}%; old ${oldResult.text.slice(0, 160)} | new ${newResult.text.slice(0, 160)}`);
}

// Write tools: same input, then compare what each app stored.
const writes = [
  ['M123', 'maak_klant', { naam: 'Flowrun MCP Klant', email: 'flowrun-mcp@voorbeeld.test', telefoon: '0612345678' }, "select count(*) from aquatech.users where email = 'flowrun-mcp@voorbeeld.test'", "select count(*) from hub.customers where email = 'flowrun-mcp@voorbeeld.test'"],
  ['M129', 'boek_uren', { werkorderNummer: workOrderNumber, uren: 1.5, datum: today, soort: 'werk', notitie: 'flowrun-mcp' }, "select count(*) from aquatech.work_order_hours where note = 'flowrun-mcp'", "select count(*) from hub.work_order_hours where note = 'flowrun-mcp'"],
  ['M130', 'boek_materiaal', { werkorderNummer: workOrderNumber, artikelcode: articleCode, aantal: 1, datum: today, notitie: 'flowrun-mcp' }, "select count(*) from aquatech.work_order_materials where note = 'flowrun-mcp'", "select count(*) from hub.work_order_materials where note = 'flowrun-mcp'"],
  ['M131', 'maak_concept_werkorder', { klantId: customerId, titel: 'Flowrun MCP werkorder', instructies: 'Test', stappen: [{ titel: 'Controle', uren: 1 }] }, "select count(*) from aquatech.work_orders where title = 'Flowrun MCP werkorder'", "select count(*) from hub.work_orders where title = 'Flowrun MCP werkorder'"],
  ['M132', 'maak_concept_offerte', { klantId: customerId, titel: 'Flowrun MCP offerte', regels: [{ artikelcode: articleCode, aantal: 2 }] }, "select count(*) from aquatech.quotes where title = 'Flowrun MCP offerte'", "select count(*) from hub.quotes where title = 'Flowrun MCP offerte'"],
];
for (const [id, name, args, oldSql, newSql] of writes) {
  const [oldResult, newResult] = [await call(OLD_MCP, oldConnection.token, name, args), await call(NEW_MCP, newConnection.token, name, args)];
  const [oldRows, newRows] = [await one(oldSql), await one(newSql)];
  const same = oldResult.error === newResult.error && String(oldRows) === String(newRows);
  record(`F7:${id}`, `MCP ${name}`, same ? 'same' : 'different',
    `error old/new ${oldResult.error}/${newResult.error}; stored old/new ${oldRows}/${newRows}; old ${oldResult.text.slice(0, 160)} | new ${newResult.text.slice(0, 160)}`);
}

// Planner tools: plan_maken -> plan_details -> plan_omzetten (offerte).
const planArgs = { naam: 'Flowrun MCP plan', klantId: customerId, vlakken: [{ soort: 'lawn', naam: 'Gazon', punten: square }], druk: 3.5, debiet: 1.8 };
const oldPlan = await call(OLD_MCP, oldConnection.token, 'plan_maken', planArgs);
const newPlan = await call(NEW_MCP, newConnection.token, 'plan_maken', planArgs);
/**
 * Plan id from a plan_maken answer.
 * @param {object} result Parsed tool result.
 * @returns {string|undefined} Plan id.
 */
const planIdOf = (result) => result.data?.planId || result.data?.plan?.id || result.text.match(/[0-9a-f-]{36}/)?.[0];
record('F7:M133', 'MCP plan_maken (10 x 8 m lawn, 3.5 bar, 1.8 m3/h)', oldPlan.error === newPlan.error && recall(oldPlan.data, newPlan.data) >= 0.8 ? 'same' : 'different',
  `error old/new ${oldPlan.error}/${newPlan.error}; recall ${(recall(oldPlan.data, newPlan.data) * 100).toFixed(0)}%; old ${oldPlan.text.slice(0, 200)} | new ${newPlan.text.slice(0, 200)}`);
const [oldPlanId, newPlanId] = [planIdOf(oldPlan), planIdOf(newPlan)];
if (oldPlanId && newPlanId) {
  const [oldDetails, newDetails] = [await call(OLD_MCP, oldConnection.token, 'plan_details', { planId: oldPlanId }), await call(NEW_MCP, newConnection.token, 'plan_details', { planId: newPlanId })];
  record('F7:M134', 'MCP plan_details', oldDetails.error === newDetails.error && recall(oldDetails.data, newDetails.data) >= 0.8 ? 'same' : 'different', `recall ${(recall(oldDetails.data, newDetails.data) * 100).toFixed(0)}%; old ${oldDetails.text.slice(0, 160)} | new ${newDetails.text.slice(0, 160)}`);
  const convert = { naar: 'offerte', klantId: customerId, titel: 'Flowrun MCP plan-offerte', ookMetOpenPunten: true };
  const [oldConverted, newConverted] = [await call(OLD_MCP, oldConnection.token, 'plan_omzetten', { ...convert, planId: oldPlanId }), await call(NEW_MCP, newConnection.token, 'plan_omzetten', { ...convert, planId: newPlanId })];
  const [oldQuotes, newQuotes] = [await one("select count(*) from aquatech.quotes where title = 'Flowrun MCP plan-offerte'"), await one("select count(*) from hub.quotes where title = 'Flowrun MCP plan-offerte'")];
  record('F7:M135', 'MCP plan_omzetten naar offerte', oldConverted.error === newConverted.error && String(oldQuotes) === String(newQuotes) ? 'same' : 'different', `stored old/new ${oldQuotes}/${newQuotes}; old ${oldConverted.text.slice(0, 160)} | new ${newConverted.text.slice(0, 160)}`);
} else record('F7:M134', 'MCP plan_details + plan_omzetten', 'not run', `no plan id old ${oldPlanId} new ${newPlanId}`);

// Refresh, connections list, revoke: the token stops working afterwards in both apps.
const refreshOld = await fetch(`${OLD_BASE}/oauth/token`, { method: 'POST', headers: { 'content-type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ grant_type: 'refresh_token', refresh_token: oldConnection.refresh, client_id: oldConnection.clientId }) });
const refreshNew = await fetch(`${NEW_BASE}/api/oauth/token`, { method: 'POST', headers: { 'content-type': 'application/x-www-form-urlencoded', accept: 'application/json' }, body: new URLSearchParams({ grant_type: 'refresh_token', refresh_token: newConnection.refresh, client_id: newConnection.clientId }) });
const [oldTokens, newTokens] = [await refreshOld.json(), await refreshNew.json()];
const oldUser = await oldAs(ROLE);
const newUser = await newAs(ROLE);
const [oldList2, newList2] = [await oldUser.call('GET', '/api/account/connections'), await newUser.call('GET', '/api/ai-connector/connections')];
const revokeOld = await fetch(`${OLD_BASE}/oauth/revoke`, { method: 'POST', headers: { 'content-type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ token: oldTokens.refresh_token || '', client_id: oldConnection.clientId }) });
const revokeNew = await fetch(`${NEW_BASE}/api/oauth/revoke`, { method: 'POST', headers: { 'content-type': 'application/x-www-form-urlencoded', accept: 'application/json' }, body: new URLSearchParams({ token: newTokens.refresh_token || '', client_id: newConnection.clientId }) });
const [afterOld, afterNew] = [await rpc(OLD_MCP, oldTokens.access_token, 'tools/list'), await rpc(NEW_MCP, newTokens.access_token, 'tools/list')];
record('F7c', 'OAuth refresh (rotation), connections list, revoke', refreshOld.status === refreshNew.status && afterOld.status === afterNew.status ? 'same' : 'different',
  `refresh ${refreshOld.status}/${refreshNew.status}; connections ${oldList2.status}/${newList2.status}; revoke ${revokeOld.status}/${revokeNew.status}; MCP after revoke ${afterOld.status}/${afterNew.status}`);
await close();
