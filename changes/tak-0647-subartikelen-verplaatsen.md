---
titel: Meerdere subartikelen tegelijk verplaatsen
bump: minor
---

## Nieuws
- [artikelen.bewerken] Vink in de lijst Subartikelen meerdere rijen aan en klik op "Verplaatsen". Ze gaan in één keer naar een bestaand of een nieuw hoofdartikel. Code, voorraad en prijzen blijven gelijk.
- [artikelen.bewerken] Zoek je losse artikelen bij "Onder hoofdproduct zetten", dan vink je er meerdere aan en voeg je ze samen toe. De zoekopdracht blijft staan.
- [artikelen.bewerken] Ook vanuit de artikellijst kun je nu subartikelen onder een ander hoofdproduct zetten. Je ziet vooraf dat ze hun huidige hoofdproduct verlaten.

## Changelog
- Melding: TAK-0647. `POST /api/articles/{id}/link-items` en `POST /api/articles/merge` nemen met `move` ook subartikelen van een ander hoofdproduct aan: allemaal of geen, onder een slot.
