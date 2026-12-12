---
titel: Retouren, terugbetalen en verzendmail in de nieuwe app
---

## Nieuws
- [beheer] De nieuwe app kan retouren van webshopbestellingen afhandelen en online betalingen via Mollie terugbetalen.
- Klanten krijgen per zending een verzendmail met de track & trace-link.

## Changelog
Nieuwe stack (ADR 0057-0059): retouren (`web_returns`, `web_return_lines`, migratie 0480; shop-API en beheer-API, terugboeken via de poort `ReturnStock`, event `WebReturnCompleted`), terugbetalen via Mollie (`web_order_refunds`, migratie 0481; queue-job, idempotent, afstemmen elke 15 minuten, event `WebOrderRefunded`), scheduler-rondes in `routes/console.php`: onbetaalde online bestellingen vervallen na 24 uur, verzendmail per zending (`mail_sent_at`, migratie 0521), geparkeerde DPD-labels opslaan of opruimen. Annuleren gedeeld in `OrderCancellation`. Geen nieuwe dependencies.
