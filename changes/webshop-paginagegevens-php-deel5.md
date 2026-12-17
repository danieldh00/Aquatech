---
titel: Winkelwagen, zoeken, groothandel en accountpagina's halen hun gegevens uit de nieuwe app
---

## Nieuws
- De winkelwagen, de zoekpagina, het groothandelsvenster en de accountpagina's van de webshop (inloggen, registreren, wachtwoord, e-mailadres bevestigen, Mijn account, Mijn bestellingen, projectlijsten en offertes) halen hun gegevens nu uit de nieuwe app, niet meer uit de oude webshop. Voor klanten verandert er niets.
- [beheer] Afhalen staat standaard uit. Het kan nog steeds aan in Beheer > Webshop > Verzenden.

## Changelog
- Melding: TAK-0183 (part 5). Laravel builds the view models of /winkelwagen/, /zoeken/, /groothandel/ and the account pages (also under /test/) itself: CartPageModel, SearchPageModel (+ NativeShopPages::search with the 40/min limit and search-miss recording) (+ CartPrices, CheckoutCarts::fromPriced), WholesalePageModel and AccountPageModel; NativeShopPages::cart, ::wholesale, ::account and ::frame. Refused wholesale, account and quote forms and the account login wall redraw from these models, without the old storefront.
- Proven equal to the old storefront on generated cases: 240 cart, 200 search, 120 wholesale and 240 account cases (winkelmodellen.mjs -> winkelmodellen-winkelwagen.json, -zoeken.json, -groothandel.json, -account.json).
- Fix: the last-list cookie length counts UTF-16 units like the storefront did. Pickup is off by default (ShippingSettings).
