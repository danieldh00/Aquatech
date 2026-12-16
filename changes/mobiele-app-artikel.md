---
titel: Mobiele app (deel 5): artikel en aandacht nodig
---

## Nieuws
- [voorraad] In de mobiele app (/pwa) opent een artikel uit de zoekbalk nu een eigen artikelscherm: op voorraad, onderweg (met de inkooporders erbij), verkoop- en inkoopprijs, voorkeursleverancier, locatie en gereserveerd. Knoppen voor Voorraad tellen, Bestellen, Foto toevoegen en Bekijk in webshop; "Alle blokken" opent het volledige artikel. Nodig: recht *Mobiele app: artikel*.
- [voorraad] Het startscherm van de app toont *Aandacht nodig*: zendingen waarvan de vrije dagen bijna op zijn, inkooporders die te laat zijn en orders die na 3 dagen nog niet bevestigd zijn. Daaronder *Recent vastgelegd*: de laatste gesprekken en foto's.

## Changelog
Melding: TAK-0036. `GET /api/purchasing/attention` (aandacht + recent, recht `pwa.inkoop`) en `GET /api/purchasing/articles/{article}/incoming` (open aantal per geplaatste magazijnorder, rechten `voorraad` en `pwa.artikel`). Recht `pwa.artikel` (vereist `pwa` en `voorraad`), migratie 0632 zet het bij de beheerdersrol; migratie 0633: index voor Recent vastgelegd. Scherm `/pwa/artikelen/:id`; zoektreffers naar artikelen en inkooporders openen in de app.
