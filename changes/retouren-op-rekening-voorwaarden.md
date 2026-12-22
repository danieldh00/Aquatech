---
titel: Retouren, op rekening en voorwaarden per klant geregeld
bump: minor
---

## Nieuws
- [klanten.inzien] Op rekening betalen staat voortaan per klant aan of uit, op de klantkaart. Het staat voor iedereen uit tot een beheerder het aanzet; daar vul je ook een maximaal openstaand bedrag in.
- [verkooporders.inzien] Bestellingen en geaccepteerde offertes van klanten die niet op rekening mogen, betalen vooraf. Picken kan pas na betaling. Komt het geld via de bank binnen, klik dan op de bestelling op Betaling ontvangen.
- [verkooporders.inzien] Op een bestelling voer je zelf een retour in, ook voor zakelijke klanten en ook na de bedenktijd.
- [verkooporders.inzien] Op een bestelling uit de webshop zie je wanneer de klant akkoord ging met de voorwaarden en welke teksten toen golden.
- [beheer] Nieuw in Beheer > Webshop > Retouren: de bedenktijd voor particulieren. Zakelijke klanten zien in de webshop niets meer over retourneren.
- [webshop.inzien] De pagina Verzenden en retouren krijgt vaste delen. Gebruik de koppen Verzending, Retourneren en Herroepingsrecht; de links onderaan de webshop gaan er dan vanzelf heen.

## Changelog
- Returns: consumers and guests only, period from receipt, setting `shopReturnOptions`; staff entry on the order (`entered_by`). ADR 0173, Melding: TAK-0370.
- On account: `customers.on_account_allowed` and `on_account_limit_cents`, decided on the server for shop, manual and quote orders; other orders are paid up front, bank payments are registered by staff. The setting `shopPayment.on_account` is gone. Melding: TAK-0371.
- Terms: policy page with fixed anchors, footer links, redirect of `herroepingsrecht` once replaced, checkout agreement with versioned texts (`shop_terms_versions`). Melding: TAK-0372.
