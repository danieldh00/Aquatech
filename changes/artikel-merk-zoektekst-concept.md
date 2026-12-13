---
titel: Artikel: merk, zoektitel, zoekomschrijving en filter Alleen concepten
---

## Nieuws
- Bij een artikel staan nu Merk, Titel voor zoekmachines en Omschrijving voor zoekmachines onder Webshop.
- De artikellijst heeft weer het filter Alleen concepten: artikelen die nog niet in de webshop staan.

## Changelog
- Migratie 0548: `brand`, `seo_title`, `seo_description` op `shop_article_terms`; de catalogusfeed levert ze mee en de import van de oude app neemt ze over.
- `GET /api/articles?concept=1` toont artikelen zonder gepubliceerde webshopvoorwaarden.
