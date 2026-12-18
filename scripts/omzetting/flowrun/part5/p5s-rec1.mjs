import { verdict } from './p5s-lib.mjs';
verdict('O342', 'same', 'convert accepted quote -> order 201/201 total 145.20 both (WEB-/VO- numbering by design); not accepted 409/409; has work order 409/409; installateur 403/403');
verdict('O346', 'by design', 'send: invalid to 400/422; no mail server old 409 not_configured (stays concept) vs new 200 verzonden (mail via Graph, sandbox has no old mailer)');
verdict('O347', 'same', 'DELETE share 200/200 both');
verdict('O348', 'same', 'POST share 200/200 token link made, status -> verzonden both; public GET with token 200/200 (old needs url in body, new uses appPublicUrl)');
verdict('O084', 'same', 'admin purge old 200 {ok}; new DELETE /quotes/{id} 204, GET after 404 both; accepted+follow-up guard 409 in both (seen on delete)');
verdict('O289', 'same', 'public respond: invalid 400/422, akkoord 200/200 state akkoord total 72.60 both, deposit invoice 21.78 both, 2nd answer 409/409, afgewezen 200/200. WO: old makes WO, new makes order VO (verkooporder-automatisch, by design)');
