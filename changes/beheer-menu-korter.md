---
titel: Korter menu in Beheer en minder schakelaars
---

## Nieuws
- [instellingen.inzien] Beheer heeft minder menupunten. Kleuren, Documentopmaak en Mail-opmaak staan als tabbladen onder Huisstijl. Betalen en Mollie staan samen bij Koppelingen, onder Betalen (Mollie). Oude links en "Zoek instelling…" werken nog.
- [systeem.inzien] Logboek en Auditlog staan samen onder Systeem, bij Logboeken.
- [instellingen.inzien] Zakelijke kortingen is weg uit Beheer. Prijsafspraken bepaalt al langer de prijs van zakelijke klanten; er verandert geen prijs.
- [plannen.alle] Plannen staat alleen nog bij Installatie. Je ziet daar dezelfde plannen van iedereen.
- [instellingen.inzien] De mobiele app heeft nog drie schakelaars: Mobiele app, Pushmeldingen op de telefoon en Klantnotities. Een onderdeel staat aan als de module zelf aan staat. Wil je iets voor iemand verbergen, haal dan het recht uit de rol.
- [instellingen.inzien] Verlaat je Instellingen, Kleuren, Documentopmaak, Mail-opmaak, Betalen, Mollie, Microsoft 365 of AI-sleutel met wijzigingen die nog niet zijn opgeslagen, dan vraagt de app eerst of dat klopt.

## Changelog
Removed from Beheer: Zakelijke kortingen (screen, `/api/webshop/category-discounts` and the category discount in `ShopPricer`), Overname oude app
(screen and `/api/admin/overname`) and the second entry Plannen; the old addresses redirect. The table `shop_category_discounts` stays and is read by nothing.
The 13 part switches of the mobile app are gone from `ModuleRegistry`: screens, API and push kinds follow the module they are about.
The Beheer menu has entries with tabs (`beheer-menu.ts`, `BeheerLayout.vue`), and `BeheerLayout` guards unsaved input of the forms in it.
Melding: TAK-0469, TAK-0470, TAK-0471.
