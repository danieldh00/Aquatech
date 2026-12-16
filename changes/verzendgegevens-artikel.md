---
titel: Verzendgegevens per artikel
---

## Nieuws
- [voorraad] Op het artikelscherm staat het nieuwe blok Verzendgegevens: per eenheid en per verpakking een vorm (stuk, doos, zak of rol) met maten en gewicht. Een rol meet je met buiten- en binnendiameter en hoogte. Een subartikel zonder eigen gegevens gebruikt die van zijn artikelgroep; een verpakking zonder gegevens krijgt het gewicht berekend uit de basiseenheid.

## Changelog
- Nieuw: `articles.shipping_specs` (jsonb, migratie 0627) met per eenheid vorm en maten in mm; het gewicht van de basiseenheid blijft `articles.weight_grams`. Routes `GET|PUT /api/articles/{id}/shipping` (recht `voorraad`), service `Articles\ShippingSpecs` (validatie, terugval artikelgroep en verpakking, buitenmaat). Kaart `ArticleShipping.vue` op het artikelscherm. Melding: TAK-0035 (deel 1).
