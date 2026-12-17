---
titel: Categoriepagina's halen hun gegevens uit de nieuwe app
---

## Nieuws
- De hoofdcategorie- en categoriepagina's van de webshop (met filters, sortering, verpakkingen en specificatiefilters) halen hun gegevens nu uit de nieuwe app, niet meer uit de oude webshop. Voor klanten verandert er niets.

## Changelog
- Melding: TAK-0183 (part 3). Laravel builds the view model of /groep/<slug>/ and /categorie/<slug>/ (also under /test/) itself: BrowsePageModel (port of groupRoute/categoryRoute + browsePageModel), ShopSpecFilters (applySpecFilters/specQuery), ShopListPackagings (packagingsForMany in API mode), ShopQuery + JsList + QueryObject (the address query exactly as Express/qs read it). The page remembers itself as last list (cookie aquatech_laatste_lijst) when ordering is on. ShopModelSource also caches the list-page parts of the feed (articles by code, specification attributes and filters).
- Proven equal to the old storefront on 220 generated category cases (filters, prices, stock, sorting, paging, packagings incl. staff-only, specification filters, odd addresses) and 1500 query strings (winkelmodellen.mjs -> winkelmodellen-lijsten.json, WinkelmodellenLijstenTest).
- Still from the old storefront: an unknown category (404 page) and a preview (?voorbeeld=1).
