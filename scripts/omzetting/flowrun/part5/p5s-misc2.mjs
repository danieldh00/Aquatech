import { oldAs, newAs } from '../lib/login.mjs';
import { one, all, close } from '../lib/db.mjs';
import { verdict, brief, call, cls } from './p5s-lib.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder'), oI = await oldAs('installateur'), nI = await newAs('installateur'), oK = await oldAs('klant1'), nK = await newAs('klant1');
// document layout
const og = (await call(o, 'GET', '/api/admin/document-layout')).json.layout, ng = (await call(n, 'GET', '/api/admin/document-layout')).json.data;
const op = await call(o, 'PUT', '/api/admin/document-layout', { layout: { ...og, footerText: 'P5 voettekst', font: 'serif', headerStyle: 'plain' } });
const np = await call(n, 'PUT', '/api/admin/document-layout', { layout: { ...ng, footerText: 'P5 voettekst', font: 'serif', headerStyle: 'plain' } });
const np2 = np.status >= 400 ? await call(n, 'PUT', '/api/admin/document-layout', { ...ng, footerText: 'P5 voettekst', font: 'serif', headerStyle: 'plain' }) : np;
const og2 = (await call(o, 'GET', '/api/admin/document-layout')).json.layout, ng2 = (await call(n, 'GET', '/api/admin/document-layout')).json.data;
const bad = [await call(o, 'PUT', '/api/admin/document-layout', { layout: { ...og, font: 'comic' } }), await call(n, 'PUT', '/api/admin/document-layout', { layout: { ...ng, font: 'comic' } })];
const bad2 = [await call(o, 'PUT', '/api/admin/document-layout', { layout: { ...og, headerColor: '#ffffff' } }), await call(n, 'PUT', '/api/admin/document-layout', { layout: { ...ng, headerColor: '#ffffff' } })];
const ik = [await call(oI, 'PUT', '/api/admin/document-layout', { layout: og }), await call(nI, 'PUT', '/api/admin/document-layout', { layout: ng })];
console.log('layout', op.status, np.status, np2.status, brief(np).slice(0, 200), og2.footerText, ng2.footerText, og2.font, ng2.font, 'bad font', bad.map((x) => x.status), 'low contrast', bad2.map((x) => x.status), 'inst', ik.map((x) => x.status));
verdict('O054', op.status === 200 && np2.status === 200 && og2.footerText === ng2.footerText && og2.font === ng2.font && cls(ik[0].status) === cls(ik[1].status) ? 'same' : 'different', `document layout PUT ${op.status}/${np2.status} stored footer/font/headerStyle equal=${og2.footerText === ng2.footerText && og2.font === ng2.font && og2.headerStyle === ng2.headerStyle}; invalid font ${bad[0].status}/${bad[1].status}; low-contrast header color ${bad2[0].status}/${bad2[1].status}; installateur ${ik[0].status}/${ik[1].status}`);
await call(o, 'PUT', '/api/admin/document-layout', { layout: og }); await call(n, 'PUT', '/api/admin/document-layout', { layout: ng });
// link customers
const l = [await call(o, 'POST', '/api/workorders/link-customers', {}), await call(n, 'POST', '/api/workorders/link-customers', {})];
const lk = [await call(oK, 'POST', '/api/workorders/link-customers', {}), await call(nK, 'POST', '/api/workorders/link-customers', {})];
console.log('link', l.map(brief), lk.map((x) => x.status));
verdict('O545', l[0].status === 200 && l[1].status === 200 && cls(lk[0].status) === cls(lk[1].status) ? 'same' : 'different', `link-customers ${l[0].status}/${l[1].status} ${JSON.stringify(l[0].json).slice(0, 60)} vs ${JSON.stringify(l[1].json).slice(0, 60)}; klant ${lk[0].status}/${lk[1].status}`);
await close();
