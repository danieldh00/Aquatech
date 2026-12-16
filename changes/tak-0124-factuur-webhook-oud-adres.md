---
titel: Online factuurbetalingen van rond de overstap worden alsnog verwerkt
---

## Nieuws
- [facturen] Een factuur die online is betaald via een betaallink uit de oude app wordt nu ook in de nieuwe app op betaald gezet. Elk uur kijkt de app bij Mollie na of er betalingen zijn gemist; de betaalpagina van Mollie is in het Nederlands.

## Changelog
- Melding: TAK-0124. Het oude webhookadres `/app/api/public/invoice-payment/{id}/webhook` gaat via nginx naar Laravel (`invoices.payments.webhook-old`, zelfde controller). Een betaling zonder rij in `invoice_payments` wordt overgenomen als Mollie zelf bevestigt dat hij bij die factuur hoort (metadata, bedrag > 0, definitieve factuur).
- Nieuwe ronde `facturen-betalingen-afstemmen` (elk uur, 7 dagen terug): open pogingen en onbekende betalingen van onze facturen worden bij Mollie nagevraagd (`InvoicePaymentGateway::since`, alleen pagina's op api.mollie.com); idempotent, audit `factuurbetalingen_afgestemd` met aantallen.
- Mollie-betaling voor een factuur vraagt `locale: nl_NL`, zoals de oude app.
- Rooktest controleert dat het oude webhookadres Laravel bereikt.
