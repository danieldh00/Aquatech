---
titel: Webshop-aanvragen herkenbaar in Verkoop > Offertes
---

## Nieuws
- [offertes] In Verkoop > Offertes kun je filteren op Bron: Webshop-aanvraag. Een nieuwe aanvraag heet "Concept – te beoordelen" en toont bovenaan het project, de gewenste leverdatum, de contactpersoon en de opmerking van de klant.

## Changelog
Melding: TAK-0044. Migratie 0622 `quotes.source` (`webshop` of leeg, gezet bij het aanmaken; bestaande aanvragen herkend aan de notitie). Filter `source=webshop` op `GET /api/quotes`, veld `source` in de offerte, melding bovenaan de offerte-editor.
