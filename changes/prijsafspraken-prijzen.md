---
titel: Prijsafspraken gelden in winkelwagen, bestellingen en offertes
---

## Nieuws
- [beheer] Zakelijke klanten betalen nu de prijs uit hun prijsafspraken: in de winkelwagen, bij bestellingen, bij het zoeken van artikelen in een offerte en in de AI-koppeling (prijs voor klant). Een opslag ziet de klant nergens: alleen de eindprijs. De bestaande categoriekortingen staan nu in prijsgroep Basis en klanten met een vaste groothandelskorting in een groep "Groothandel X%".
- [voorraad] Nieuw vinkje "Geen klantkorting" op het artikel: geen korting uit prijsgroep of categorieafspraak, een opslag en een afspraak op het artikel gelden wel.

## Changelog
Prijsafspraken deel 4 (Melding: TAK-0043, ADR 0150): `ShopPricer` rekent zakelijke klanten met klantkaart via `CustomerPriceRules`; `GET /api/quotes/articles?customer_id=` geeft de klantprijs (`CustomerPrices`); artikelveld `no_customer_discount`; migratie 0551 zet categoriekortingen en vaste groothandelskortingen om naar prijsgroepen.
