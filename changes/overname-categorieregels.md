---
titel: Categorieregels uit de oude app alsnog overgenomen
---

## Nieuws
- [beheer] Prijsfactoren, zakelijke kortingen en levermethodes per categorie uit de oude app komen nu mee, ook als de oude webshop het standaardmenu gebruikte. Bij de volgende start worden de ontbrekende regels één keer aangevuld; wat je hier al hebt ingesteld blijft staan.

## Changelog
- Takeover (TAK-0098): `LegacyMenuCategories` matches an old webshop menu slug to an article category on the slug of its name, else on the name of the old menu node (published, else draft, else the default tree in `ContentDefaults`).
- Business discounts and delivery rules per category are taken over by `artikelen:import-oud --auto` after the categories exist (`categoryRulesImport`); the settings step runs before the articles and found no categories. Unmatched slugs are reported.
- Price factors per category: a run that skipped categories retries only the category factors once (`categories_retried_at`), filling only empty factors.
