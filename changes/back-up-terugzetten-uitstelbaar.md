---
titel: Volledig terugzetten van een back-up werkt ook met voorraadmeldingen en webshopstatistiek
---

## Nieuws
- [beheer] Een app-back-up (ook de kopie in Google Drive) is nu altijd volledig terug te zetten, ook als er AI-tekstconcepten, voorraadmeldingen of webshopstatistiek in staan.

## Changelog
Audit 1.47.8 DB-01: migratie 106 maakt alle niet-uitstelbare foreign keys (`item_text_drafts`, `stock_alerts`, `shop_search_misses`, `shop_funnel_days`) uitstelbaar, zodat `SET CONSTRAINTS ALL DEFERRED` bij het terugzetten werkt. Test: geen niet-uitstelbare foreign key in het schema en terugzetten met rijen in die tabellen.
