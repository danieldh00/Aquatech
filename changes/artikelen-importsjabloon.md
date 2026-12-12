---
titel: Nieuwe artikelen importeren met een compact Excel-sjabloon
---

## Nieuws
- [voorraad] Op Alle artikelen staan nu de knoppen Importsjabloon downloaden en Artikelen importeren. Je vult het sjabloon met 12 kolommen in, ziet eerst een controle en slaat daarna pas op.
- [voorraad] Nieuwe artikelen zijn direct bruikbaar maar blijven verborgen in de webshop. Bestaat de code al, dan wordt alleen de inkoopprijs bijgewerkt. Regels met een fout (met rijnummer en reden) kun je als Excel downloaden.

## Changelog
Melding: TAK-0019. Nieuwe import `artikelen/item-import-new.js` (`/api/stock/import-new[/fields]`, recht voorraad, 30 per uur): 12 kolommen (code, omschrijving, leveranciersnummer, leveranciercode, inkoopprijs, eenheid, hoofd- en tweede categorie, merk, voorraadstatus, prijsbepaling, waarde); niets nieuws aanmaken (eenheid, categorie, merk, leverancier en status moeten bestaan); nieuw artikel met `shopSync: false`; leverancier via `suppliers.setForItem`. De bestaande Excel-import (Import & export) blijft ongewijzigd. De gedeelde importdialoog kent `errorsName` (foutenoverzicht als Excel) en `lists` (tabblad Toegestane waarden).
