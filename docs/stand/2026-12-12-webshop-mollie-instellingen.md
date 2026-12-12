# Webshop: Mollie via Instellingen (2026-12-12)

## Wat
- Instellingen `shopPublicUrl` (webadres van de webshop) en `mollieApiKey` (geheim, versleuteld) in Beheer > Instellingen, sectie *Webshop: online betalen*.
- `PaymentGateway` gebonden aan `SettingsPayments`: Mollie met de sleutel uit de instellingen; `UnconfiguredPayments` vervalt.
- Terugkeerpagina en webhook komen uit `shopPublicUrl`; het veld `redirect_url` in `POST /api/shop/orders/{id}/payment` vervalt (wordt genegeerd).
- Race starten/annuleren dicht: beide vergrendelen de bestelling; een betaling die tijdens annuleren wordt aangemaakt wordt niet opgeslagen (409 `not_payable`).

## Keuzes van de bouwer
Alle in ADR 0046.

## Handwerk voor de eigenaar
- Bij livegang: webadres van de webshop en Mollie-sleutel invullen in Beheer > Instellingen.
