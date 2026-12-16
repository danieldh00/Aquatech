---
titel: Klant wijzigt een open bestelling zelf
---

## Nieuws
- [webshop] In Mijn account kun je een open bestelling zelf wijzigen: aantallen aanpassen, regels verwijderen en een artikel toevoegen. Is de bestelling al betaald of zijn we begonnen met picken, dan kun je alleen nog toevoegen of een aantal verhogen. Het personeel kan wijzigen door de klant per bestelling uitzetten.

## Changelog
TAK-0041 deel 3: formulier "Bestelling wijzigen" op de bestelpagina (`storefront-order-pages.js`, `POST /bestelling/:id/wijzigen`) naar de webshop-API `POST /api/shop/account/orders/:id/changes`. Vaste foutmeldingen, geen prijs van de klant.
