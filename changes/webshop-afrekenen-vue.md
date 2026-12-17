---
titel: Afrekenen, bestelpagina en planner-aanmelding in de nieuwe techniek
---

## Nieuws
- [beheer] Webshop: afrekenen, de pagina van een bestelling en de aanmeldpagina van de planner werken nu ook in de nieuwe techniek. Ze zien er precies hetzelfde uit en werken hetzelfde. Dit staat meteen aan; uitzetten kan alleen bij een storing in Beheer > Instellingen > Webshop: nieuwe techniek.
- Webshop: het afrekenformulier past nu op een telefoon; je hoeft niet meer opzij te scrollen.

## Changelog
- Checkout `/afrekenen/`, order page `/bestelling/<id>/` and planner sign-up `/planner/` drawn with Vue + Inertia SSR (Melding: TAK-0179): setting `shopVueCheckout` (default on), planner follows `shopVueAccount`; previews under `/test/`. The checkout, guest-account, return, return-withdraw, packing slip upload and planner forms go through Laravel to the old handler at `/__shop-vm/<address>` byte for byte; a re-render comes back as view model, everything else passes through. nginx `@shop_form` has no error interception, so a POST is never re-sent; a failure is a 502 page. The payment redirect `betalen/` and the invoice PDF go the same way (no fallback).
- Checkout at 375 px no longer 460-530 px wide: `.address-lookup` grid columns `minmax(0, 1fr)` (Melding: TAK-0180).
