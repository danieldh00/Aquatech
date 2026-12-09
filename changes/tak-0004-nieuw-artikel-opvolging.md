---
titel: Nieuw artikel opslaan betrouwbaarder
---

## Nieuws
- [voorraad] Een nieuw artikel opslaan wacht nu altijd op de lijst met webshopcategorieën, zodat een artikel niet per ongeluk zonder categorie live gaat.

## Changelog
Melding: TAK-0004 (opvolging op de review). `ArtikelenNew.create` laadt eerst de categorielijst voordat de categoriecontrole draait; alleen het aanmaken zelf staat in de try, zodat een fout daarna (afbeelding, PDF, openen) nooit tot een tweede aanmaak (409) leidt. Test: `nieuw-artikel-formulier.test.js`.
