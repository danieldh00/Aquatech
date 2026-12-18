import { as, call } from './p6op-lib.mjs';
const k = await as('klant1');
const r = await call(k.n, 'POST', '/api/portal/requests', { kind: 'overig', urgent: false, subject: 'p6op schema', description: 'Controle van het antwoord van de server.', installation_id: null, address: '', phone: '', email: 'a@b.nl', preferred: '' });
console.log(r.status, Object.keys(r.json || {}).join(','), JSON.stringify(r.json?.photos), r.json?.open);
const g = await call(k.n, 'GET', '/api/portal/requests/' + r.json.id); console.log('GET keys', Object.keys(g.json).join(','), g.json.open);
process.exit(0);
