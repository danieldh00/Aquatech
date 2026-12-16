---
titel: Verzendklasse in bulk bewerken en in Excel
---

## Nieuws
- [voorraad, beheer] Bij Artikelen > Bulk bewerken kun je nu de verzendklasse van meerdere artikelen tegelijk instellen, of laten teruggaan naar "volgt artikelgroep of categorie". Je ziet eerst een controle met oud en nieuw per artikel.
- [voorraad, beheer] De Excel-export van artikelen heeft een kolom Verzendklasse. Bij het importeren zet je de naam van een klasse uit Beheer > Webshop > Verzenden in die kolom, of "volgt"; een leeg vakje laat het artikel zoals het is.

## Changelog
- Artikelen: `POST /api/articles/bulk` (actie `set`) neemt `shipping_class_id` en `shipping_class_clear`; `GET /api/articles/catalogue` geeft `shipping_classes` voor de keuzelijst. Excel-export/import heeft kolom Verzendklasse (`ArticleImport::fields`, klassennaam of "volgt", onbekende naam geeft een fout in de controle). Melding: TAK-0080 (deel 4).
