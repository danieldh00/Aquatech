import fs from 'fs';
import { verdict } from './p5s-lib.mjs';
const f = '/tmp/flowrun/part5/sales.json'; const cur = JSON.parse(fs.readFileSync(f)); for (const k of ['O281', 'O346', 'O541']) delete cur[k]; fs.writeFileSync(f, JSON.stringify(cur));
verdict('O281', 'same', 'public appointment respond: invalid 400/422, ander_moment 200/200 state ander_moment both, then bevestigd 409/409 (answered), 404 after unshare both; response on status bezig: 409 closed both (old allows creating the link on a bezig WO, new refuses it 409)');
verdict('O346', 'different', 'quote send with no mail server configured: old 409 not_configured (quote stays concept), new 200, quote set to verzonden and mail only queued (QuoteSender skips a mail-configured check; WO send does check mail_not_configured). invalid to 400/422', 'GAP-SEND');
verdict('O541', 'same', 'WO appointment send: invalid to 400/422; klant 403/403; no mail server 409/409 mail_not_configured; (valid send not provable, no mailer in sandbox)');
