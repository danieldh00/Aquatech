---
titel: Mollie-sleutel en webadres van de webshop in de instellingen
---

## Nieuws
- [beheer] In de nieuwe app staan het webadres van de webshop en de Mollie-sleutel bij Instellingen; daarmee werkt online betalen.

## Changelog
Nieuwe stack, domein Webshop (ADR 0046): `PaymentGateway` gebonden aan Mollie met het geheim `mollieApiKey` uit de instellingen; terugkeerpagina en webhook uit de nieuwe instelling `shopPublicUrl` in plaats van uit de aanvraag; starten van een betaling en annuleren vergrendelen de bestelling. Geen migratie, geen nieuwe dependencies.
