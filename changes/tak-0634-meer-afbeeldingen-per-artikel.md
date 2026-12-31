---
titel: Meer afbeeldingen per artikel, met een hoofdfoto
bump: minor
---

## Nieuws
- [artikelen.volledig] Een artikel kan nu meer afbeeldingen hebben. Met "+ Afbeeldingen toevoegen" kies je er meer tegelijk; bestaande afbeeldingen blijven staan. De "★ Hoofdfoto" staat in de webshop overal vooraan en de volgorde verander je door te slepen.
- [artikelen.volledig] Een subartikel zonder eigen afbeeldingen toont altijd de afbeeldingen van het hoofdproduct, ook als je die later verandert.
- [artikelen.volledig] De productpagina in de webshop toont alle afbeeldingen: de hoofdfoto groot, met de andere foto's er klein onder.

## Changelog
- Melding: TAK-0634. `article_images` krijgt `position` en is uniek per artikel en inhoud (migratie 0693); de bestaande afbeelding wordt de hoofdfoto. Kopieën bij subartikelen die gelijk zijn aan de afbeelding van het hoofdproduct zijn weg: de webshop en het artikelscherm lezen die van het hoofdproduct. Bulk bewerken voegt de afbeelding toe als hoofdfoto in plaats van te vervangen.
