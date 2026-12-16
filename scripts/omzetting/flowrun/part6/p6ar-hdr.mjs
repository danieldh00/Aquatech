import fs from 'fs';
import { as, rawNew, close } from './p6ar-lib.mjs';
const { n } = await as('beheerder');
const r = await rawNew(n, 'GET', '/api/articles/import/template'); fs.writeFileSync('/tmp/p6ar-tpl.xlsx', r.buf);
const c = await rawNew(n, 'GET', '/api/stock/count-sheet'); fs.writeFileSync('/tmp/p6ar-count.xlsx', c.buf); console.log(c.status, c.ct);
await close();
