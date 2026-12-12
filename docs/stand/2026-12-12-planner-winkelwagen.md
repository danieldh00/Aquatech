# Planner: link naar de webshop en Alles in winkelwagen (2026-12-12)

## Wat
- `frontend/src/planner/shop.ts`: `plannerShopOf(modules)` uit `/api/me` (module `webshop`, bestellen met `webshop-bestellen`); `page.ts` geeft dat als `api/config.shop` aan de oude plannercode.
- `/api/public/planner-catalog` geeft `ordering` (planner zonder account: *Materiaal bestellen*).
- Het formulier gaat ongewijzigd naar `/winkelwagen/planner/` van de Node-shop, die sinds ADR 0061 op de nieuwe API prijst.

## Volgt
Niets in de planner; open punten van de planner staan in de standbestanden van de planner-PR's.

## Handwerk voor de eigenaar
Geen.
