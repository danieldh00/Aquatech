import fs from 'fs';
import { verdict } from './p5s-lib.mjs';
const f = '/tmp/flowrun/part5/sales.json'; const cur = JSON.parse(fs.readFileSync(f)); delete cur.O530; delete cur.O538; fs.writeFileSync(f, JSON.stringify(cur));
verdict('O530', 'by design', 'hours PUT 200/200 invalid 400/422. Only deviation: PUT with minutes only on an entry that has start/end: old ignores minutes (recomputes 240 from times), new honours minutes and clears the times (90). With times or cleared times both identical');
verdict('O538', 'same', 'photo PATCH kind/caption/customer_visible 200/200 stored equal (old 0, new false); invalid kind old 200 ignored vs new 422');
verdict('O535', 'same', 'photo upload 201/201 (old base64 JSON, new multipart) kind/mime/size equal; invalid 400/422; klant 403/403. customer_visible default old visible, new internal (ADR 0081, by design)');
