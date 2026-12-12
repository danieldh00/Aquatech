---
titel: Facturen online betalen en automatische betalingsherinneringen in de nieuwe versie
---

## Nieuws
- [facturen] In de nieuwe versie staat in de factuurmail een betaallink: de klant betaalt direct online en de factuur gaat vanzelf op betaald.
- [facturen] Betalingsherinneringen en aanmaningen gaan vanzelf uit als een factuur na de vervaldatum open staat. Dagen, onderwerp en tekst stel je in onder Facturen > Instellingen. Op de factuur zie je welke herinneringen en online betalingen er waren.

## Changelog
Nieuwe stack (ADR 0053): `invoice_payments` (migratie 0412) en `invoice_reminders` (0413). `Invoices\Payments`: Mollie-poort met Idempotency-Key, ondertekende betaallink `GET /api/public/invoices/{id}/pay/{sig}` (HMAC uit `APP_KEY`, verloopt), webhook `POST /api/public/invoices/{id}/payments` (uitkomst altijd uit Mollie, betaald onder rijslot, betaling na credit gemeld), portaal-API `/api/portal/invoices`. `Invoices\Reminders`: instelling `paymentReminders`, module `betalingsherinneringen`, uurronde in `routes/console.php`, mail met PDF via de queue, instellingen-API `/api/invoices/reminders/settings`. Overname `factuurbetalingen:import-oud --auto` als stap `factuurbetalingen` in de eerste-start-keten. SPA: kaart Betalingsherinneringen in Factuurinstellingen, online betalingen en herinneringen op de factuur.
