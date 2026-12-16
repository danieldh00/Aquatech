---
titel: Werkorder toont materiaalregels zonder voorraadartikel
---

## Nieuws
- [werkorders] Het blok Voorraad op een werkorder toont onder "Niet op voorraad" de materiaalregels zonder voorraadartikel, en onder "Maat kiezen" de regels met een artikelgroep. Voor deze regels wordt niets gereserveerd.

## Changelog
`GET /api/workorders/{id}/stock` geeft ook `not_in_stock` en `choose_sub_item` (`WorkOrderStock::unreserved`); blok Voorraad in `WerkorderView.vue` (Melding: TAK-0105).
