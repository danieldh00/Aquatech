---
titel: Startpagina van de webshop via de nieuwe techniek (schakelaar)
---

## Nieuws
- [beheer] Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek zet je de startpagina aan via de nieuwe app. Hij ziet er precies hetzelfde uit en werkt hetzelfde, ook het aanvraagformulier voor zakelijke klanten. Uit (standaard) is het de oude pagina; terugzetten is de schakelaar weer uit. Proberen kan altijd op /test/.

## Changelog
- Home page behind setting `shopVueHome` (default off, ADR 0154 addendum, Melding: TAK-0163): nginx `location = /` and `= /test/` to Laravel, `LiveHomePageController` draws `Shop/HomePage` with SSR when on, otherwise (and on failure, other methods) `X-Accel-Redirect: @old_shop`. View model `storefront-vue-home-model.js` on `/__shop-vm/`; the old `/` route became `cmsRoute('/')`. Check `shop-ssr-snelheid` also times the home page.
