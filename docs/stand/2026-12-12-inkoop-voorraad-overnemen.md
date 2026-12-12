# Inkoop en voorraad overnemen uit de oude app (2026-12-12)

## Wat
- `inkoop:import-oud` en `voorraad:import-oud` (ADR 0036, 0037): `--dry-run`, `--auto`, `--organisatie=`; idempotent, geld in centen, id's blijven gelijk.
- Beide staan in de eerste-start-stap na `mail:import-oud` en slaan stil over zolang de artikelen (en leveranciers) ontbreken; de uitkomst staat in de interne instellingen `purchasingImport` en `stockImport`.
- Hulpklasse `Support\Legacy\LegacyValue` en `LegacySchema::hasColumn` voor volgende overnames.
- Tests met een nagebootst oud schema: `LegacyPurchasingImportTest`, `LegacyStockImportTest`.

## Open
- `artikelen:import-oud` en `klanten:import-oud` hebben nog geen `--auto`; tot dan wachten deze twee stappen vergeefs.
- Reserveringen van webbestellingen blijven staan tot de bestelling zelf is overgenomen; bij een niet overgenomen bestelling blijft de reservering hangen.
- Vracht op lagen en kostregels zijn niet meegenomen (de nieuwe stack kent vracht nog niet).

## Handwerk voor de eigenaar
Geen: alles loopt bij de eerste start (stappen in `docs/omzetting/cutover.md`).
