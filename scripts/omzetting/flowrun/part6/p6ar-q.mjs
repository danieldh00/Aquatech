import { as, call, snip, close, all } from '/home/user/Aquatech/scripts/omzetting/flowrun/part6/p6ar-lib.mjs';
const { o, n } = await as('beheerder');
const oc = await call(o, 'GET', '/api/stock/code-conversion');
console.log(Object.keys(oc.json.items[0]), JSON.stringify(oc.json.items.find(i=>i.proposedCode||i.status)||oc.json.items[0]), oc.json.items.length, JSON.stringify(oc.json.groups).slice(0,200));
let after = '', found, total = 0;
for (let i = 0; i < 40; i++) { const r = await call(n, 'GET', '/api/articles/code-conversion' + (after ? '?after=' + after : '')); total += r.json.items.length; found = r.json.items.find((x) => x.status && x.status !== 'geen_soort'); if (found) break; if (!r.json.next_after) break; after = r.json.next_after; }
console.log(total, JSON.stringify(found), JSON.stringify((await call(n,'GET','/api/articles/code-conversion')).json.kinds).slice(0,200));
await close();
