# ADR 0122: Levermethodes en zakelijke kortingen per categorie in Beheer

**Status:** levermethodes geldig; Zakelijke kortingen vervallen op 2026-12-24 (TAK-0469), vervangen door Prijsafspraken (ADR 0150) · **Datum:** 2026-12-12 · **Vult aan:** ADR 0045 (kortingen per categorie), ADR 0085 (instellingen overnemen), ADR 0093 (levermethodes per categorie)

## Context
De API voor levermethodes per categorie (`/api/webshop/delivery-rules`) en zakelijke kortingen per categorie (`/api/webshop/category-discounts`) bestond, maar zonder scherm in de beheer-SPA. De oude kortingen (`categoryDiscounts`, per webshop-slug) stonden geparkeerd.

## Besluit
- **Schermen** onder Beheer > Webshop: *Levermethodes* (`/app/beheer/webshop/levermethodes`) en *Zakelijke kortingen* (`/app/beheer/webshop/zakelijke-kortingen`), recht `beheer`, zoals de oude schermen: per regel een categorie (pad *Hoofd › Sub*) en een waarde; levermethodes in de oude schrijfwijze `dpd:1-99, pallet:100-`, korting in procenten (opgeslagen in basispunten). Eén gedeeld onderdeel `CategoryRows.vue`. De lijst wordt als geheel vervangen (bestaande API).
- **Prijsregels** stonden al in `ShopPricer` en blijven: diepste categorie met korting wint; een eigen zakelijke prijs en een verpakking met eigen prijs gaan voor; groothandel = hoogste van staffel, klant en categorie (nooit opgeteld); particulier nooit een categoriekorting. Het scherm legt dat uit.
- **Overname** `categoryDiscounts`: dezelfde koppeling op slug als de levermethodes (ADR 0093), nu één gedeelde hulp in `LegacySettingsImport` (`categoriesBySlug`/`categoryOf`): telt alleen als precies één actieve categorie die naam heeft. Schrijft rijen in `shop_category_discounts`, alleen als daar nog niets staat (anders `al ingesteld`). Status `overgenomen`.

## Gevolg
- Beide regels zijn zonder API-kennis te beheren; een onbekende of dubbele categorienaam uit de oude app moet na de overstap opnieuw worden ingevoerd.
- Tests: `ImportLegacySettingsTest`, `WebshopRegelsView.spec.ts`; de prijsregels blijven gedekt door `BusinessOrdersTest`, `ShopApiTest`, `PriceRulesTest`.
