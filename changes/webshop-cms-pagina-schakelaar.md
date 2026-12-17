---
titel: Kennisbank, adviespagina's en vaste pagina's van de webshop via de nieuwe techniek (schakelaar)
---

## Nieuws
- [beheer] Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek zet je Over ons, de vaste pagina's, de kennisbank en de adviespagina's aan via de nieuwe app. Ze zien er precies hetzelfde uit en werken hetzelfde. Uit (standaard) zijn het de oude pagina's; terugzetten is de schakelaar weer uit. Proberen kan altijd op /test/kennisbank/, /test/advies/, /test/over-ons/ en /test/pagina/<naam>/.
- [beheer] Bewaking: een nieuwe controle laat elk uur zien hoe snel de oude en de nieuwe webshoppagina's zijn.

## Changelog
- CMS pages behind setting `shopVueCms` (default off, ADR 0154 addendum, Melding: TAK-0161): nginx locations for `/over-ons/`, `/pagina/`, `/kennisbank/`, `/advies/` (and `/test/…`) to Laravel, `LiveCmsPageController` draws `Shop/CmsPage` with SSR when on, otherwise (and on failure, other methods, deeper addresses, no trailing slash) `X-Accel-Redirect: @old_shop`. View models in `storefront-vue-cms-model.js` on the internal `/__shop-vm/…`; the old routes became `cmsRoute`/`sendCms` (same redirect, 404 and visibility rules).
- Monitoring check `shop-ssr-snelheid` (`ShopSsrTiming`): hourly median of the old and the new page per kind, shown on the Bewaking screen (a passing check can now carry an `info` line), warning above +100 ms.
