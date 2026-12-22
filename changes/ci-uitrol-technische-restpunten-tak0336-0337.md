---
titel: Achtergrondtaken lopen elkaar niet meer in de weg
---

## Changelog
- Scheduled rounds that ask Mollie or GO! Express (unpaid orders, refunds, invoice payments, transport status) run as a job on the queue for long work, so a slow service no longer holds up the scheduler (Melding: TAK-0337).
- One statement instead of three sets the organisation of a new database connection (Melding: TAK-0337).
- Servertaak 0002 only starts an app and a web image of the same commit; host task 041 and VPS task 007 put it on the servers (Melding: TAK-0336).
- Smoke tests on the Playwright version of the frontend (two known vulnerabilities gone) and included in Renovate (Melding: TAK-0336).
- Remains of the old test environment removed: `egress.proef.conf` and its check (Melding: TAK-0337).
