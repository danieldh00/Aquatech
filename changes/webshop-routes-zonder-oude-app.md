---
titel: Webshopbestanden, formulieren en SEO-bestanden uit de nieuwe app
---

## Nieuws
- Afbeeldingen, lettertypen, stijl- en scriptbestanden van de webshop, artikelfoto's, PDF-downloads, robots.txt, de sitemap, llms.txt, de productfeed, de zoeksuggesties, het adres opzoeken bij postcode en de btw-nummercontrole komen nu uit de nieuwe app, niet meer uit de oude webshop. Ook alle formulieren van de webshop (inloggen, registreren, wachtwoord, e-mail bevestigen, zakelijk account, winkelwagen, Vaak samen besteld, voorraadmelding, offerte aanvragen, projectlijst opslaan, contact en de acties van het groothandelsvenster) worden nu door de nieuwe app afgehandeld. Voor klanten verandert er niets; het groothandelsvenster toont de uitkomst van een actie nu ook in de nieuwe pagina.

## Changelog
- Melding: TAK-0184. nginx serves the shop's static files from the web image (`shop-assets.mjs` copies them at build time, same Cache-Control as the storefront); Laravel serves artikelfoto, media, artikel-pdf, robots.txt, sitemap.xml, llms.txt, productfeed.xml, zoeken/suggesties, adres, btw and uitloggen (ShopFileController, ShopUtilityController, ShopSeoController, ShopLookupController, ShopGate).
- Catalogue\ShopSearch is a port of the storefront search (stems, typo distance, tiers); Catalogue\ShopSeoFiles builds sitemap, llms.txt and the Merchant Center feed. Proven byte-equal to the old storefront on 30 generated cases and 180 searches (scripts/omzetting/pariteit/zoekenenseo.mjs + ZoekenEnSeoTest).
- Same answers, limits (240/min, suggesties 120/min, adres 30/min, btw 10/min), 405/404 behaviour, weak ETag/304 and headers as the storefront. Deviations are listed in docs/stand/2026-12-17-shop-routes-zonder-oude-app.md.
- Form POSTs of the shop are Laravel's (nginx 419 -> @shop_form): ShopAccountFormController, ShopCartFormController, ShopContactFormController, ShopWholesaleFormController, through the same API controllers in-process (ShopAccountApi). Vue WholesalePage shows the action outcome and keeps the pasted list.
