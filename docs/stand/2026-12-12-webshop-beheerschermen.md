# Webshop-instellingen in Beheer (2026-12-12)

## Wat
- Beheer > Webshop > Levermethodes en Zakelijke kortingen (ADR 0122) op de bestaande API.
- Overname van de oude zakelijke kortingen (`categoryDiscounts`) op slug naar artikelcategorie.

## Handwerk voor de eigenaar
- Na de overstap controleren of de kortingen en levermethodes bij de juiste categorieën staan; een categorie met een andere of dubbele naam moet opnieuw worden ingevoerd.

## Verzenden en zoekmachines (ADR 0123)
- Beheer > Webshop > Verzenden (methodes, tarieven per land en gewicht of aantal, gratis vanaf, levertijden, afhalen, standaardgewicht) en Beheer > Webshop > Zoekmachines (vrijgave, standaard dicht).
- De Node-shop leest beide in de API-stand uit `GET /api/shop/catalogue`; de API weigert een uitgezette methode (409 `shipping_method_off`) zodra de instelling hier is opgeslagen.
- Overname: `shopShipping` (euro's naar centen) en `shopSeo` (alleen `indexing`), status `overgenomen`.

## Handwerk voor de eigenaar
- Na de overname de tarieven in Beheer > Webshop > Verzenden nalopen en één keer opslaan (dan geldt ook de controle in de API).
- Zoekmachines pas openzetten bij de livegang.
