---
titel: Winkelwagen van de webshop via de nieuwe techniek (schakelaar)
---

## Nieuws
- [beheer] Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek zet je de winkelwagen aan via de nieuwe app. Hij ziet er precies hetzelfde uit en werkt hetzelfde: aantallen wijzigen, verwijderen, offerte, projectlijst en verzendkosten. Uit (standaard) is het de oude pagina; terugzetten is de schakelaar weer uit. Proberen kan altijd op /test/winkelwagen/.

## Changelog
- Cart page behind setting `shopVueCart` (default off, ADR 0154 addendum, Melding: TAK-0164): nginx `location = /winkelwagen/` and `= /test/winkelwagen/` to Laravel, `LiveCartPageController` draws `Shop/CartPage` with SSR when on, otherwise (and on failure, POST, every other path below `/winkelwagen/`) `X-Accel-Redirect: @old_shop`. View model `storefront-vue-cart-model.js` on `/__shop-vm/winkelwagen/`; the old GET route became `cartHandler`. Forms on the `/test/` page post to the real cart. The cart has no timing sample in `shop-ssr-snelheid` (it needs a visitor's cookie).
