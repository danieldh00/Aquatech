import fs from 'fs';
import { verdict } from './p5s-lib.mjs';
const f = '/tmp/flowrun/part5/sales.json'; const cur = JSON.parse(fs.readFileSync(f)); for (const k of ['O521', 'O148']) delete cur[k]; fs.writeFileSync(f, JSON.stringify(cur));
verdict('O521', 'same', 'create WO from accepted quote 201/201 (6 steps, 1 material both); klant 403/403. Differences: 2nd WO for same quote old 201 vs new 409 has_work_order (stricter); empty body old 400 vs new 201 standalone WO without quote (new feature)');
verdict('O148', 'same', 'admin purge old 200 (row removed) vs new 204 (row kept as wiped shell: title/customer/hours/photos cleared, number kept); installateur 403/403');
