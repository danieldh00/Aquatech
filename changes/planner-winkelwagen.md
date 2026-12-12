---
titel: Planner terug naar de webshop in de nieuwe versie
---

## Nieuws
- [plannen] In de nieuwe versie staat in de planner weer de link terug naar de webshop en de knop *Alles in winkelwagen* onder de stuklijst, als de webshop aan staat.

## Changelog
Nieuwe stack: de plannerpagina leidt `shop` af uit de modulevlaggen van `/api/me` (`webshop`; bestellen alleen met `webshop-bestellen`), zoals `/api/config` van de oude app. `/api/public/planner-catalog` geeft `ordering` mee, zodat de planner zonder account *Materiaal bestellen* toont. Het formulier gaat naar `/winkelwagen/planner/` van de webshop (draait op de nieuwe API).
