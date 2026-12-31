---
titel: Standaardwaarde voor specificaties per categorie
bump: minor
---

## Nieuws
- [artikelen.volledig] Bij Beheer > Artikelen: specificaties vul je per kenmerk een standaardwaarde in. Die geldt meteen voor alle artikelen in de categorie en de subcategorieën die zelf geen waarde hebben, ook in de webshop.
- [artikelen.inzien] Op het artikel staat een standaardwaarde grijs en cursief. Een eigen waarde op het artikel of de variant gaat altijd voor.

## Changelog
Default specification value per category (Melding: TAK-0629): `category_spec_attributes.default_values` (migration 0691), worked out while reading in `SpecSchema`; used by the article grid, the shop catalogue and the Excel download, where it is marked "(standaard categorie)". It never switches on a filter.
