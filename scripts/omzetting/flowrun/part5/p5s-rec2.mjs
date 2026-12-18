import { verdict } from './p5s-lib.mjs';
import fs from 'fs';
const cur = JSON.parse(fs.readFileSync('/tmp/flowrun/part5/sales.json')); delete cur.O160; fs.writeFileSync('/tmp/flowrun/part5/sales.json', JSON.stringify(cur));
verdict('O160', 'by design', 'invite: new 200 sent; old 409 only because the sandbox seed is a test environment (old refuses invites outside main org; tenants gone ADR 0017); installateur 403/403');
