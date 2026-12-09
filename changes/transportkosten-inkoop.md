---
titel: Transportkosten bij de inkoop vastleggen
---

## Nieuws
- [voorraad] Bij een artikel kun je onder Prijzen en prijsbepaling de transportkosten van de inkoop invullen (euro per eenheid). Alleen voor intern gebruik: klanten zien het nergens. Het veld zit ook in de import en export met Excel.

## Changelog
Nieuwe kolom `stock_items.transport_cost` (migratie 113, NUMERIC(14,4), leeg = 0). Veld `transportCost` in de artikel-API (opslaan, wissen, validatie), het artikelformulier, de Excel-import en -export; een nieuw subartikel neemt de waarde van de artikelgroep over. Het bedrag wordt alleen vastgelegd en heeft nog geen invloed op marge, prijsfactor of voorraadwaarde. Melding: TAK-0007.
