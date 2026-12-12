# Stand 2026-12-12: voorraad en telling (golf 2)

## Wat er staat
- **Domein `Stock`** (`backend/app/Domains/Stock/`): stand, minimum, *bestellen tot* en locatie per artikel, mutaties met FIFO-lagen en kostregels, reserveringen, KPI's, boeken van ontvangst en correctie, telling uit Excel (`POST /api/stock/count-import`). Recht `voorraad`. Migraties 0230-0231.
- **Domein `StockCounts`** (`backend/app/Domains/StockCounts/`): voorraadtelling met bevroren tellijst, blind tellen (ook voor de picker), hertellen, afsluiten met wachtwoord en annuleren. Migratie 0300.
- **Schermen** in de SPA, menugroep Artikelen: Voorraad (KPI's, Toon, boeken, instellingen), Gereserveerd, Mutaties, Telling (lijst en één telling).
- **Artikelen:** keuzelijst *Toon* heeft nu ook *Met voorraad* en *Onder minimum*.
- **Besluit:** ADR 0030.

## Wat nog niet
- Telstaat en telformulier als PDF en het telrapport.
- Bestelvoorstel, vracht en ontvangst op inkooporders (thread Inkoop).
- Reserveren en afboeken op werkorders (golf 4) en tellen in de orderpick-app (golf 4).
- De knop voor de Excel-telling op de pagina Import/export (thread Artikelen-rest).
- De import van de gegevens uit de oude database.

## Handwerk voor de eigenaar
- Geen. De migraties draaien bij de uitrol mee; er is geen servertaak nodig.
