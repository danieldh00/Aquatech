---
titel: Pompcurve bij pompen
---

## Nieuws
- [artikelen.volledig] Bij Beheer > Artikelen: specificaties zet je per categorie "Pompcurve" aan. Het artikelscherm krijgt dan een blok "Pompcurve", waar je de punten per variant invult of met "Uit PDF lezen" laat voorstellen. De webshop tekent er een grafiek van, met de gekozen pomp in blauw en de rest van de serie in grijs.

## Changelog
Pompcurve per artikel: schakelaar per categorie (`item_categories.pump_curve`), punten in `article_pump_curves` (migratie 0696), blok op het artikelscherm met voorstel uit de PDF, en een grafiek met tabel op de productpagina (`shop-assets/pompcurve.js`). (Melding: TAK-0637) Een opengeklapte tabel "Specificaties" blijft open bij wisselen tussen incl. en excl. btw. (Melding: TAK-0638)
