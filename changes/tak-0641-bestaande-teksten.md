---
titel: Specificaties: ook bestaande teksten in het Nederlands
---

## Nieuws
- [artikelen.volledig] "Informatie ophalen uit PDF of foto" en "Kenmerken opzoeken" zetten nu ook teksten die al ingevuld waren in het Nederlands, bijvoorbeeld "STAINLESS STEEL AISI 304" wordt "RVS 304". Onder het veld staat wat er stond; pas na "Opslaan" wordt het bewaard.
- [artikelen.volledig] De tabel met specificaties blijft klein na het ophalen: onder elk veld staat één korte regel, en de uitleg zie je na een klik.

## Changelog
Teksten op het scherm naar het Nederlands als voorstel (`SpecDutch`, POST `/api/articles/{article}/specs/dutch`), en een compacte bronregel in het raster. (Melding: TAK-0641)
Het nog niet uitgebrachte kenmerktype "Bereik" is weer verwijderd; migratie 0704 maakt er een tekst van met behoud van de waarden. (Melding: TAK-0640)
