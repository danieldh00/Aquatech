---
titel: Categoriepagina's van de webshop via de nieuwe techniek (schakelaar)
---

## Nieuws
- [beheer] Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek zet je de pagina's van hoofdcategorieën en categorieën aan via de nieuwe app. Ze zien er precies hetzelfde uit en werken hetzelfde (filters, sorteren, pagina's). Uit (standaard) is de oude pagina; terugzetten is de schakelaar weer uit.

## Changelog
- Real `/groep/<name>/` and `/categorie/<name>/` pages behind setting `shopVueBrowse` (default off, ADR 0154 addendum, Melding: TAK-0155): nginx location to Laravel, `LiveBrowsePageController` draws with SSR (`Shop/BrowsePage`) when on, otherwise (and on failure, other methods, other paths, an address without trailing slash) `X-Accel-Redirect: @old_shop` serves the old storefront. View model `browsePageModel` on the internal `/__shop-vm/groep|categorie/`. `ShopPageRenderer` is shared with the product page; product cards in lists get the Verpakking choice as a Vue component. The product page switch now also hands an address without trailing slash to the old storefront (it redirects). Inventory of the old shop (`docs/shop-ssr/`) with a guard test.
