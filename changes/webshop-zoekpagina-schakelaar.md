---
titel: Zoekpagina van de webshop via de nieuwe techniek (schakelaar)
---

## Nieuws
- [beheer] Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek zet je de zoekpagina aan via de nieuwe app. Ze ziet er precies hetzelfde uit en werkt hetzelfde. Uit (standaard) is de oude pagina; terugzetten is de schakelaar weer uit. Proberen kan altijd op /test/zoeken/?q=slang.

## Changelog
- Real `/zoeken/` page behind setting `shopVueSearch` (default off, ADR 0154 addendum, Melding: TAK-0158): nginx `location = /zoeken/` to Laravel, `LiveSearchPageController` draws with SSR (`Shop/SearchPage`) when on, otherwise (and on failure, other methods, other paths such as the suggestions, an address without trailing slash) `X-Accel-Redirect: @old_shop`. View model `searchPageModel` on the internal `/__shop-vm/zoeken/`; `/test/zoeken/` sends `X-Shop-Test` so test visits are not recorded as searches without result. `ShopPageRenderer` answers `Server-Timing` and `scripts/shop-ssr/meting/ttfb.sh` measures TTFB on a live server. The "Alles / Alleen op voorraad" line is now the shared component `StockFilter`.
