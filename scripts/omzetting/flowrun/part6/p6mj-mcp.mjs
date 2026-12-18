// Part 6 O013: a user revokes an own AI connection from the profile (old DELETE /api/account/connections/:id, new DELETE
// /api/ai-connector/connections/:grant): list, delete, token dead afterwards, other user cannot delete, 404 on again.
import { oldToken, newToken, rpc, OLD_MCP, NEW_MCP } from '../lib/mcp.mjs';
import { oldAs, newAs } from '../lib/login.mjs';
import { close } from '../lib/db.mjs';

const ROLE = 'installateur2';
// The AI connection is a module / setting: switch it on in both (it was left off by an earlier run) and restore it at the end.
const [oldAdmin, newAdmin] = [await oldAs('beheerder'), await newAs('beheerder')];
const oldBefore = (await oldAdmin.call('GET', '/api/admin/settings')).json?.settings?.aiConnector;
const modulesBefore = (await newAdmin.call('GET', '/api/admin/modules')).json;
const flagsBefore = Object.fromEntries(modulesBefore.data.map((module) => [module.key, module.on]));
await oldAdmin.call('PUT', '/api/admin/settings', { aiConnector: true });
await newAdmin.call('PUT', '/api/admin/modules', { flags: { ...flagsBefore, 'ai-koppeling': true } });
const [oldConn, newConn] = [await oldToken(ROLE), await newToken(ROLE)];
const [oldUser, newUser, oldOther, newOther] = [await oldAs(ROLE), await newAs(ROLE), await oldAs('installateur'), await newAs('installateur')];
console.log('steps', JSON.stringify(oldConn.steps), JSON.stringify(newConn.steps));
const oldList = await oldUser.call('GET', '/api/account/connections');
const newList = await newUser.call('GET', '/api/ai-connector/connections');
const oldItems = oldList.json?.connections || oldList.json?.items || oldList.json;
const newItems = newList.json?.connections || newList.json?.items || newList.json?.data || newList.json;
console.log('old list', oldList.status, JSON.stringify(oldItems).slice(0, 300));
console.log('new list', newList.status, JSON.stringify(newItems).slice(0, 300));
const oldId = oldItems.at(-1).id, newId = newItems.at(-1).id;
const before = [await rpc(OLD_MCP, oldConn.token, 'tools/list'), await rpc(NEW_MCP, newConn.token, 'tools/list')];
const otherOld = await oldOther.call('DELETE', `/api/account/connections/${oldId}`);
const otherNew = await newOther.call('DELETE', `/api/ai-connector/connections/${newId}`);
const delOld = await oldUser.call('DELETE', `/api/account/connections/${oldId}`);
const delNew = await newUser.call('DELETE', `/api/ai-connector/connections/${newId}`);
const after = [await rpc(OLD_MCP, oldConn.token, 'tools/list'), await rpc(NEW_MCP, newConn.token, 'tools/list')];
const againOld = await oldUser.call('DELETE', `/api/account/connections/${oldId}`);
const againNew = await newUser.call('DELETE', `/api/ai-connector/connections/${newId}`);
const listAfter = [await oldUser.call('GET', '/api/account/connections'), await newUser.call('GET', '/api/ai-connector/connections')];
console.log(JSON.stringify({ tokenBefore: before.map((x) => x.status), other: [otherOld.status, otherNew.status], del: [delOld.status, delNew.status], tokenAfter: after.map((x) => x.status), again: [againOld.status, againNew.status], listAfter: listAfter.map((x) => x.status) }));
await oldAdmin.call('PUT', '/api/admin/settings', { aiConnector: oldBefore ?? false });
await newAdmin.call('PUT', '/api/admin/modules', { flags: flagsBefore });
await close();
