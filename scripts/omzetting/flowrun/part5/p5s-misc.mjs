import { oldAs, newAs } from '../lib/login.mjs';
import { client } from '../lib/client.mjs';
import { NEW_BASE, OLD_BASE } from '../lib/env.mjs';
import { one, all, close } from '../lib/db.mjs';
import { verdict, brief, call, cls } from './p5s-lib.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder'), oI = await oldAs('installateur'), nI = await newAs('installateur'), oK = await oldAs('klant1'), nK = await newAs('klant1');
// sprinkler library: round trip
const og = (await call(o, 'GET', '/api/sprinkler-library')).json, ng = (await call(n, 'GET', '/api/sprinkler-library')).json;
const lib = { bodies: [...og.own.bodies, { key: 'P5-BODY', brand: 'P5', name: 'P5 body', code: 'P5-BODY', popup: 10, mount: 'sproeikop', regBar: 2.5, minBar: 2, maxBar: 4, price: 5, active: true }], nozzles: og.own.nozzles };
const nlib = { bodies: [...ng.own.bodies, { key: 'P5-BODY', brand: 'P5', name: 'P5 body', code: 'P5-BODY', popup: 10, mount: 'sproeikop', regBar: 2.5, minBar: 2, maxBar: 4, price: 5, active: true }], nozzles: ng.own.nozzles };
const op = await call(o, 'PUT', '/api/sprinkler-library', lib), np = await call(n, 'PUT', '/api/sprinkler-library', nlib);
const og2 = (await call(o, 'GET', '/api/sprinkler-library')).json, ng2 = (await call(n, 'GET', '/api/sprinkler-library')).json;
const pb = [await call(o, 'PUT', '/api/sprinkler-library', { bodies: 'x' }), await call(n, 'PUT', '/api/sprinkler-library', { bodies: 'x' })];
const pk = [await call(oI, 'PUT', '/api/sprinkler-library', lib), await call(nI, 'PUT', '/api/sprinkler-library', nlib)];
verdict('O360', op.status === 200 && np.status === 200 && og2.own.bodies.length === ng2.own.bodies.length && cls(pb[0].status) === cls(pb[1].status) && cls(pk[0].status) === cls(pk[1].status) ? 'same' : 'different', `sprinkler lib PUT ${op.status}/${np.status} bodies ${og2.own.bodies.length}/${ng2.own.bodies.length}; invalid ${pb[0].status}/${pb[1].status}; installateur ${pk[0].status}/${pk[1].status}`);
// restore original then DELETE
await call(o, 'PUT', '/api/sprinkler-library', { bodies: og.own.bodies, nozzles: og.own.nozzles }); await call(n, 'PUT', '/api/sprinkler-library', { bodies: ng.own.bodies, nozzles: ng.own.nozzles });
const od = await call(o, 'DELETE', '/api/sprinkler-library'), nd = await call(n, 'DELETE', '/api/sprinkler-library');
const og3 = (await call(o, 'GET', '/api/sprinkler-library')).json, ng3 = (await call(n, 'GET', '/api/sprinkler-library')).json;
const dk = [await call(oK, 'DELETE', '/api/sprinkler-library'), await call(nK, 'DELETE', '/api/sprinkler-library')];
verdict('O358', od.status === 200 && nd.status === 200 && og3.own === null && ng3.own === null && cls(dk[0].status) === cls(dk[1].status) ? 'same' : 'different', `sprinkler lib reset ${od.status}/${nd.status}; own after ${JSON.stringify(og3.own)}/${JSON.stringify(ng3.own)}; klant ${dk[0].status}/${dk[1].status}`);
await call(o, 'PUT', '/api/sprinkler-library', { bodies: og.own.bodies, nozzles: og.own.nozzles }); await call(n, 'PUT', '/api/sprinkler-library', { bodies: ng.own.bodies, nozzles: ng.own.nozzles });
// public drawing
const oPub = client(OLD_BASE), nPub = client(NEW_BASE, { origin: 'http://localhost:5173' });
const info = [await oPub.call('GET', '/api/public/drawing-info?org=default-pariteit'), await nPub.call('GET', '/api/public/drawing')];
console.log('drawing info', brief(info[0]).slice(0, 160), brief(info[1]).slice(0, 160));
const dBody = { org: 'default-pariteit', name: 'Piet Tester', email: 'piet@voorbeeld.test', phone: '0612345678', question: 'Klopt het?', consent: true, data: { areas: [{ id: 'a', type: 'lawn', points: [{ x: 0, y: 0 }, { x: 5, y: 0 }, { x: 5, y: 5 }] }], elements: [], sprinklers: [], zones: [] } };
const dp = [await oPub.call('POST', '/api/public/drawing', dBody), await nPub.call('POST', '/api/public/drawing', { ...dBody })];
const dbad = [await oPub.call('POST', '/api/public/drawing', { ...dBody, name: '' }), await nPub.call('POST', '/api/public/drawing', { ...dBody, name: '' })];
const dnc = [await oPub.call('POST', '/api/public/drawing', { ...dBody, consent: false }), await nPub.call('POST', '/api/public/drawing', { ...dBody, consent: false })];
console.log('drawing', dp.map(brief).map((x) => x.slice(0, 200)), dbad.map((x) => x.status), dnc.map((x) => x.status));
verdict('O283', dp[0].status === dp[1].status && cls(dbad[0].status) === cls(dbad[1].status) ? 'same' : 'different', `public drawing submit ${dp[0].status}/${dp[1].status}; invalid name ${dbad[0].status}/${dbad[1].status}; without consent old ${dnc[0].status} new ${dnc[1].status}; ${JSON.stringify(dp[0].json).slice(0,80)} vs ${JSON.stringify(dp[1].json).slice(0,80)}`);
await close();
