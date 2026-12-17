---
titel: Technische specificaties per artikel en filters erop in de webshop
---

## Nieuws
- [beheer] Artikelen: nieuw scherm Beheer > Specificaties. Leg per productcategorie de kenmerken vast (zoals Vermogen in kW, Spanning, Aansluiting) en kies welke als filter in de webshop komen. Subcategorieën nemen de kenmerken van de bovenliggende categorie over.
- [voorraad] Artikelen: op het artikelscherm staat het blok Specificaties. Bij een artikelgroep vul je per variant in, of één keer bij "Gelijk voor alle varianten". Een blok uit Excel plakken werkt, en pk wordt uit kW berekend als het leeg is.
- [voorraad] Artikelen: bij Import en export download je de specificaties van een categorie naar Excel, vult ze aan en leest ze weer in. Eerst zie je wat er verandert, daarna voer je het door.
- [beheer] Webshop: in de nieuwe webshop filter je categorie- en zoekpagina's op deze specificaties, met aantallen per keuze. Bij een product met varianten blijven alleen de passende varianten over.

## Changelog
- Migration 0642: `spec_attributes`, `category_spec_attributes` (required, filter, filter order, filter mode range/steps), `article_spec_values` (Melding: TAK-0160). API under `/api/articles`: `spec-attributes`, `categories/{id}/specs`, `{article}/specs`, `specs/export`, `specs/import` (preview, then apply).
- Shop catalogue feed: structured rows in `specifications`, `spec_values`, `spec_category_id` per article and `specs` (attributes, filters per category). `XlsxWriter` sheets can carry drop-down lists.
- New shop only (Melding: TAK-0162): `storefront-spec-filters.js`, `specFilters` in the browse and search view models, `SpecFilters.vue`/`SpecFilterChips.vue`; `api-storefront-data.js` gets `specsOf` (owner approval in the thread).
