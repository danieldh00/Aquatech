---
titel: Betalingen en bestellingen in de webshop betrouwbaarder
---

## Nieuws
- [verkooporders.inzien] Een betaling die dubbel of te laat binnenkomt, wordt precies één keer verwerkt of teruggestort, en altijd op de juiste betaling.
- [verkooporders.inzien] Een bestelling waarvan al iets verzonden is, kun je niet meer annuleren. Voer dan een retour in.
- [verkooporders.inzien] Bij Nieuwe bestelling kun je pas bevestigen als de verzendkosten in het totaal staan.
- [verkooporders.inzien] De orderbevestiging toont de btw per tarief, net als de factuur.
- [verkooporders.inzien] Een offerteregel met een verpakking reserveert in de bestelling het juiste aantal stuks.

## Changelog
Fixes from the code review of 2026-12-23 (Melding: TAK-0387): payment checks lock the order and book in one transaction, the payment webhook answers 503 when the provider is silent, late payments are refunded on the payment itself, a refund is looked up before it fails, partly shipped orders cannot be cancelled, orders via a work order count for the on-account limit until invoiced, a reopened order gets a new reservation time, VAT per rate on the confirmation, guest token cookie after every guest checkout, wholesale prices in chunks, packaging factor on orders from a quote.
