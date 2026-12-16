import { apps, retry, put, save, cls, snip } from './p5w-lib.mjs';
import { oldAs, newAs } from '../lib/login.mjs';
import { one, all, close } from '../lib/db.mjs';
import { seed } from '../lib/env.mjs';
const { o, n } = await apps();
const PW = seed().password;
const tag = 'p5' + (Date.now() % 100000);
const O = (m, p, b) => o.call(m, p, b);
const N = (m, p, b) => retry(n, m, p, b);

// ---- USERS ----
const oc = await O('POST', '/api/admin/users', { username: tag, displayName: 'P5 Gebruiker', role: 'planner', password: 'Tuin-Plan-2026!zz' });
const nc = await N('POST', '/api/team/users', { name: 'P5 Gebruiker', email: tag + '@voorbeeld.test', role: 'planner', phone: '0611111111' });
const oid = oc.json?.id, nid = nc.json?.id;
const oRow = await all('select display_name,role,disabled,must_change_password from aquatech.users where id=$1', [oid]);
const nRow = await all('select u.name,r.key as role,u.disabled_at,u.must_change_password from hub.users u join hub.roles r on r.id=u.role_id where u.id=$1', [nid]);
put('O117', oc.status === 201 && nc.status === 201 && oRow[0]?.role === nRow[0]?.role && oRow[0]?.display_name === nRow[0]?.name ? 'same' : 'different', `create 201/201; role ${oRow[0]?.role}/${nRow[0]?.role}, name ok; must_change old ${oRow[0]?.must_change_password} new ${nRow[0]?.must_change_password} (new has invite flow)`);
// refusals
let r1 = await O('POST', '/api/admin/users', { username: 'x', role: 'planner', password: 'kort' });
let r2 = await N('POST', '/api/team/users', { name: '', email: 'nope', role: 'bestaatniet' });
put('O117', cls(r1.status) === cls(r2.status) ? 'same' : 'different', `invalid payload old ${r1.status} new ${r2.status}`);
let r3 = await O('POST', '/api/admin/users', { username: tag, displayName: 'dup', role: 'planner', password: 'Tuin-Plan-2026!zz' });
let r4 = await N('POST', '/api/team/users', { name: 'dup', email: tag + '@voorbeeld.test', role: 'planner' });
put('O117', cls(r3.status) === cls(r4.status) ? 'same' : 'different', `duplicate old ${r3.status} new ${r4.status}`);
// edit
const oe = await O('PATCH', `/api/admin/users/${oid}`, { displayName: 'P5 Gewijzigd', role: 'installateur' });
const ne = await N('PUT', `/api/team/users/${nid}`, { name: 'P5 Gewijzigd', role: 'installateur', phone: '0622222222' });
const oRow2 = (await all('select display_name,role from aquatech.users where id=$1', [oid]))[0];
const nRow2 = (await all('select u.name,r.key as role,u.phone from hub.users u join hub.roles r on r.id=u.role_id where u.id=$1', [nid]))[0];
put('O119', oe.status === 200 && ne.status === 200 && oRow2.role === nRow2.role && oRow2.display_name === nRow2.name ? 'same' : 'different', `edit ${oe.status}/${ne.status} role ${oRow2.role}/${nRow2.role} name ${oRow2.display_name}/${nRow2.name}; new phone ${nRow2.phone}`);
const oe2 = await O('PATCH', `/api/admin/users/${oid}`, { role: 'bestaatniet' });
const ne2 = await N('PUT', `/api/team/users/${nid}`, { name: 'x', role: 'bestaatniet' });
put('O119', cls(oe2.status) === cls(ne2.status) ? 'same' : 'different', `edit invalid role old ${oe2.status} new ${ne2.status}`);
// disable / enable
const od = await O('PATCH', `/api/admin/users/${oid}`, { disabled: true });
const nd = await N('POST', `/api/team/users/${nid}/disable`);
const dis = [(await one('select disabled::text from aquatech.users where id=$1', [oid])), (await one('select (disabled_at is not null)::text from hub.users where id=$1', [nid]))];
put('O118', od.status === 200 && nd.status < 300 && (dis[0] === 'true' || dis[0] === '1') && dis[1] === 'true' ? 'same' : 'different', `disable ${od.status}/${nd.status} state ${dis}`);
const oen = await O('PATCH', `/api/admin/users/${oid}`, { disabled: false });
const nen = await N('POST', `/api/team/users/${nid}/enable`);
put('O119', oen.status === 200 && nen.status < 300 ? 'same' : 'different', `enable ${oen.status}/${nen.status}`);
// logout other sessions
const ol = await O('POST', `/api/admin/users/${oid}/logout`);
const nl = await N('POST', `/api/team/users/${nid}/logout`);
put('O120', ol.status === 200 && nl.status < 300 ? 'same' : 'different', `logout user ${ol.status}/${nl.status}`);
// self-disable/self-delete refusal
const meO = (await O('GET', '/api/me')).json, meN = (await N('GET', '/api/me')).json;
const sO = await O('DELETE', `/api/admin/users/${meO.user?.id || meO.id}`);
const sN = await N('POST', `/api/team/users/${meN.user?.id || meN.data?.id || meN.id}/disable`);
put('O118', [sO.status,sN.status].every((x)=>x===409||x===422||x===400) ? 'same' : 'different', `self-delete/disable old ${sO.status} new ${sN.status} ${snip(sN)}`);
// 2FA reset
const ot = await O('DELETE', `/api/admin/users/${oid}/totp`);
const nt = await N('DELETE', `/api/team/users/${nid}/two-factor`);
put('O121', cls(ot.status) === cls(nt.status) ? 'same' : 'different', `2FA reset old ${ot.status} new ${nt.status} ${snip(nt)}`);
// rights: planner denied
const op = await oldAs('planner'), np = await newAs('planner');
const dO = await op.call('POST', '/api/admin/users', { username: 'zz' + tag, role: 'planner', password: 'Tuin-Plan-2026!zz' });
const dN = await retry(np, 'POST', '/api/team/users', { name: 'z', email: 'z' + tag + '@voorbeeld.test', role: 'planner' });
for (const id of ['O117', 'O119']) put(id, cls(dO.status) === cls(dN.status) ? 'same' : 'different', `planner create denied old ${dO.status} new ${dN.status}`);
// delete
const odl = await O('DELETE', `/api/admin/users/${oid}`);
const ndl = await N('DELETE', `/api/team/users/${nid}`, { password: PW });
const gone = [await one('select count(*)::text from aquatech.users where id=$1', [oid]), await one('select count(*)::text from hub.users where id=$1', [nid])];
put('O118', odl.status === 200 && ndl.status < 300 && gone[0] === '0' && gone[1] === '0' ? 'same' : 'different', `delete ${odl.status}/${ndl.status} rows left ${gone} ${snip(ndl)}`);

// ---- ROLES ----
const orc = await O('POST', '/api/admin/roles', { label: 'P5 Rol ' + tag, description: 'test', kind: 'medewerker', rights: ['offertes', 'klanten'] });
const nrc = await N('POST', '/api/team/roles', { name: 'P5 Rol ' + tag, description: 'test', kind: 'medewerker', rights: ['offertes', 'klanten'] });
put('O094', orc.status === 500 && nrc.status === 201 ? 'open' : orc.status === 201 && nrc.status === 201 ? 'same' : 'different', `role create ${orc.status}/${nrc.status} ${snip(nrc)}`);
const orBad = await O('POST', '/api/admin/roles', { label: '', kind: 'x', rights: ['nonsense'] });
const nrBad = await N('POST', '/api/team/roles', { name: '', kind: 'x', rights: ['nonsense'] });
put('O094', cls(orBad.status) === cls(nrBad.status) ? 'same' : 'different', `role invalid old ${orBad.status} new ${nrBad.status}`);
const okey = orc.json?.key, nrole = nrc.json?.data || nrc.json; const nkey = nrole?.key, nroleId = nrole?.id;
const oru = await O('PATCH', `/api/admin/roles/${okey}`, { label: 'P5 Rol 2', rights: ['offertes'] });
const nru = await N('PUT', `/api/team/roles/${nroleId}`, { name: 'P5 Rol 2', description: 'x', rights: ['offertes'] });
const oRights = (await one('select rights from aquatech.roles where role_key=$1 and tenant_id=$2', [okey, seed().envId])), nRights = (await one('select rights from hub.roles where key=$1', [nkey]));
put('O096', oru.status === 404 && nru.status === 200 ? 'open' : oru.status === 200 && nru.status === 200 && JSON.stringify(oRights) === JSON.stringify(nRights) ? 'same' : 'different', `role edit ${oru.status}/${nru.status} rights ${JSON.stringify(oRights)} / ${JSON.stringify(nRights)}`);
const ord = await O('DELETE', `/api/admin/roles/${okey}`);
const nrd = await N('DELETE', `/api/team/roles/${nroleId}`);
put('O095', ord.status === 404 && nrd.status < 300 ? 'open' : ord.status === 200 && nrd.status < 300 ? 'same' : 'different', `role delete ${ord.status}/${nrd.status}`);
const ord2 = await O('DELETE', `/api/admin/roles/beheerder`);
const nbeh = (await N('GET', '/api/team/roles')).json?.data?.find((x) => x.key === 'beheerder');
const nrd2 = await N('DELETE', `/api/team/roles/${nbeh?.id}`);
put('O095', 'by design', `delete default role: old resets override, new refuses (no override concept): old ${ord2.status} new ${nrd2.status} ${snip(nrd2)}`);
const odn = await op.call('POST', '/api/admin/roles', { label: 'x', kind: 'medewerker', rights: [] });
const ndn = await retry(np, 'POST', '/api/team/roles', { name: 'x', kind: 'medewerker', rights: [] });
for (const id of ['O094', 'O095', 'O096']) put(id, cls(odn.status) === cls(ndn.status) ? 'same' : 'different', `planner denied old ${odn.status} new ${ndn.status}`);

// ---- NEWS ----
const onw = await O('POST', '/api/news', { title: 'P5 nieuws', body: 'Tekst', audience: 'medewerkers', pinned: false });
const nnw = await N('POST', '/api/news', { title: 'P5 nieuws', body: 'Tekst', audience: 'medewerkers', pinned: false });
const oN = onw.json?.item, nN = nnw.json?.data || nnw.json?.item || nnw.json;
put('O203', onw.status === 201 && nnw.status === 201 ? 'same' : 'different', `news create ${onw.status}/${nnw.status} ${snip(nnw)}`);
const onb = await O('POST', '/api/news', { title: '', body: '', audience: 'x' });
const nnb = await N('POST', '/api/news', { title: '', body: '', audience: 'x' });
put('O203', cls(onb.status) === cls(nnb.status) ? 'same' : 'different', `news invalid ${onb.status}/${nnb.status}`);
const oup = await O('PUT', `/api/news/${oN?.id}`, { title: 'P5 nieuws 2', pinned: true });
const nup = await N('PUT', `/api/news/${nN?.id}`, { title: 'P5 nieuws 2', body: 'Tekst', audience: 'medewerkers', pinned: true });
const st = [await one('select title||pinned::text from aquatech.news where id=$1', [oN?.id]), await one('select title||pinned::text from hub.news where id=$1', [nN?.id])];
put('O206', oup.status === 200 && nup.status === 200 && st[0].replace('1','true').replace('0','false') === st[1] ? 'same' : 'different', `news edit ${oup.status}/${nup.status} ${st}`);
const osn = await O('POST', '/api/news/seen', {}), nsn = await N('POST', '/api/news/seen', {});
put('O207', osn.status === 200 && nsn.status < 300 ? 'same' : 'different', `seen ${osn.status}/${nsn.status}`);
const opn = await op.call('POST', '/api/news', { title: 't', body: 'b', audience: 'medewerkers' });
const npn = await retry(np, 'POST', '/api/news', { title: 't', body: 'b', audience: 'medewerkers' });
for (const id of ['O203', 'O205', 'O206']) put(id, cls(opn.status) === cls(npn.status) ? 'same' : 'different', `planner news write old ${opn.status} new ${npn.status}`);
const odl2 = await O('DELETE', `/api/news/${oN?.id}`), ndl2 = await N('DELETE', `/api/news/${nN?.id}`);
put('O205', odl2.status === 200 && ndl2.status < 300 ? 'same' : 'different', `news delete ${odl2.status}/${ndl2.status}`);
const odl3 = await O('DELETE', `/api/news/${crypto.randomUUID()}`), ndl3 = await N('DELETE', `/api/news/${crypto.randomUUID()}`);
put('O205', cls(odl3.status) === cls(ndl3.status) ? 'same' : 'different', `delete unknown ${odl3.status}/${ndl3.status}`);

// ---- PROFILE / PASSWORD ----
const pO = await O('PUT', '/api/account/profile', { phone: '06 1234 5678', preferences: { mailCopy: false } });
const meP = (await N('GET', '/api/account/profile')).json; const pd = meP.data || meP;
const pN = await N('PUT', '/api/account/profile', { name: pd.name, email: pd.email, phone: '06 1234 5678', mail_copy: false });
put('O016', pO.status === 200 && pN.status === 200 ? 'same' : 'different', `profile ${pO.status}/${pN.status} ${snip(pN)}`);
const pbO = await O('PUT', '/api/account/profile', { email: 'geen-email' });
const pbN = await N('PUT', '/api/account/profile', { name: pd.name, email: 'geen-email' });
put('O016', [pbO.status,pbN.status].every((x)=>x>=400&&x<500) ? 'same' : 'different', `profile invalid email old ${pbO.status} new ${pbN.status}`);
const wO = await O('POST', '/api/account/password', { currentPassword: 'fout', newPassword: 'Tuin-Plan-2026!aa' });
const wN = await N('PUT', '/api/auth/user/password', { current_password: 'fout', password: 'Tuin-Plan-2026!aa', password_confirmation: 'Tuin-Plan-2026!aa' });
put('O014', [wO.status,wN.status].every((x)=>x>=400&&x<500) ? 'same' : 'different', `password wrong current old ${wO.status} new ${wN.status}`);
const wO2 = await O('POST', '/api/account/password', { currentPassword: PW, newPassword: 'kort' });
const wN2 = await N('PUT', '/api/auth/user/password', { current_password: PW, password: 'kort', password_confirmation: 'kort' });
put('O014', cls(wO2.status) === cls(wN2.status) ? 'same' : 'different', `password weak old ${wO2.status} new ${wN2.status}`);
save('webshop-kern');
await close();
