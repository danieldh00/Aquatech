---
titel: Productpagina's halen hun gegevens uit de nieuwe app
---

## Nieuws
- De productpagina's van de webshop (met subartikelen, verpakkingen, levertijd, levermethodes, Past bij en Vaak samen besteld, downloads en "Lees meer") halen hun gegevens nu uit de nieuwe app, niet meer uit de oude webshop. Voor klanten verandert er niets.

## Changelog
- Melding: TAK-0183 (part 4). Laravel builds the view model of /product/<slug>/ and /product/<slug>/<verpakking>/ (also under /test/) itself: ProductPageModel (port of productRoute + productPageModel + relatedModelOf in API mode) and ShopProductFeed (detailsOf, leadInfoOf, relatedFromFeed, shippingSettingOf + the parts of sanitizeShipping the page reads). ShopModelSource caches the product parts of the feed next to the catalogue (cache key version 3). A visit counts in the funnel (step product), not for robots or staff.
- Proven equal to the old storefront on 260 generated product cases (subartikelen, packaging pages incl. hidden and staff-only, descriptions, specifications, EAN, PDFs, delivery rules, lead times, related articles and bundle, stock alerts, VAT choice, odd addresses) (winkelmodellen.mjs -> winkelmodellen-producten.json, WinkelmodellenProductenTest).
- Still from the old storefront: an unknown product or packaging (404 page) and a preview (?voorbeeld=1).
