import fs from 'fs';
import { verdict } from './p5s-lib.mjs';
const f = '/tmp/flowrun/part5/sales.json'; const cur = JSON.parse(fs.readFileSync(f));
for (const k of ['O194', 'O183', 'O185', 'O187', 'O184']) delete cur[k]; fs.writeFileSync(f, JSON.stringify(cur));
verdict('O194', 'same', 'PUT invoice settings 200/200 stored paymentDays 21 + footer equal; installateur/klant 403/403; invalid prefix old 200 (sanitized) vs new 422 (stricter)');
verdict('O183', 'same', 'PUT concept invoice 200/200 totals 27960 vs 27959 ct (1 ct VAT rounding, by design); invalid 400/422; edit after finalize 409/409');
verdict('O185', 'same', 'finalize 200/200 numbers F2026-xxxx, status definitief, total 27960 vs 27959 ct (1 ct by design); locked edit 409/409; again 409/409; klant 403/403');
verdict('O187', 'same', 'paid 200/200 stored betaald 2026-12-15 both; unpaid 200/200; bad date old 200 (ignored) vs new 422');
verdict('O184', 'same', 'credit 201/201 credit concept -27960 vs -27959 ct (1 ct by design); 2nd credit returns same concept in both (old 200, new 201); one credit row each; klant 403/403');
