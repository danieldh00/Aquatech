# Facturen: kleine punten (13 december 2026)

- Debiteuren: `GET /api/debtors/export` geeft een Excelbestand met de kolommen van de lijst plus contactgegevens. Zoeken (`q`) en totalen komen uit dezelfde bron als de lijst (`ListDebtorsController::filtered` en `totalsOf`). Knop *Exporteer naar Excel* op het scherm.
- Conceptfactuur: veld *Vervaldatum*. Een nieuwe factuurdatum of betaaltermijn wist een eigen vervaldatum, zodat die weer meebeweegt. De server blijft de vervaldatum afleiden als hij leeg is of voor de factuurdatum ligt.
- Offerte opslaan: de VIES-vraag voor een buitenlands adres is begrensd op 20 per minuut per gebruiker. Daarboven geldt de BAG-regel (buitenlands adres geweigerd).
- Tests: buitenlands adres (VIES geldig, ongeldig, zonder nummer, limiet), andere organisatie bij artikelzoeken en bij debiteuren.
