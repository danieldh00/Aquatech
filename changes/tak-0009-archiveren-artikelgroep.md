---
titel: Archiveren telt artikelgroepen niet meer mee
---

## Nieuws
- [voorraad] Bij het selecteren van artikelen tellen artikelgroepen niet meer mee in "geselecteerd" en "Archiveren". Een artikelgroep wordt alleen gearchiveerd als al zijn subartikelen gearchiveerd zijn.

## Changelog
Voorraadlijst, bulkselectie: `archivable` sluit artikelgroepen uit; na het archiveren van subartikelen archiveert `groupsToArchive` de groep alleen als er geen actief subartikel overblijft. Melding: TAK-0009.
