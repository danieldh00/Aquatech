import fs from 'fs';
import { as, rawNew, close } from './p6ar-lib.mjs';
const { n } = await as('beheerder');
const r = await rawNew(n, 'GET', '/api/customers/import/template'); fs.writeFileSync('/tmp/p6ar-ctpl.xlsx', r.buf); console.log(r.status);
await close();
