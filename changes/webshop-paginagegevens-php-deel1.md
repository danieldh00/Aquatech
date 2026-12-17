---
titel: Contactpagina haalt zijn gegevens uit de nieuwe app
---

## Nieuws
- De contactpagina van de webshop haalt zijn gegevens nu helemaal uit de nieuwe app, niet meer uit de oude webshop. Voor klanten verandert er niets. Dit is de eerste stap om de oude webshop helemaal uit te zetten.
- [beheer] Nieuwe noodschakelaar in Beheer > Instellingen > Webshop: nieuwe techniek: "Paginagegevens uit de nieuwe app" (staat standaard aan). Alleen uitzetten bij een storing.

## Changelog
- Melding: TAK-0183 (part 1). Laravel builds the view model of the contact page itself (NativeShopPages, Storefront/Models) instead of fetching it from the old storefront's /__shop-vm/: catalogue from the API feed (ShopCatalogue, port of catalogFromFeed/buildCatalog/placeIn), published content (ShopPublicContent), layout and head (ShopLayout), visitor flags and page headers (ShopPageState, AppStaffSession).
- Proven equal to the old storefront on generated feeds, menus, content and visitor flags (scripts/omzetting/pariteit/winkelmodellen.mjs + Pariteit/WinkelmodellenTest).
- ShopPageRenderer::draw draws a model built here; new setting shopPhpModels (default on, emergency off); a preview (?voorbeeld=1) keeps the storefront path.
