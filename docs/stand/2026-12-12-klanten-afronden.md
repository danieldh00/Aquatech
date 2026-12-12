# Stand 2026-12-12: Klanten afronden

## Wat er staat
- **Bulkacties** op de klantenlijst: kiezen per rij of de hele pagina, archiveren of terughalen, met per klant de reden als iets is overgeslagen.
- **Excel-import** op `/app/klanten/importeren`: voorbeeldbestand downloaden, bestand controleren (per regel nieuw, wijzigt, ongewijzigd of fout, met de wijzigingen), opslaan, eventueel foute regels overslaan.
- **Adres uit het BAG** (domein `Adres`, `GET /api/address-lookup`): het klantformulier zoekt een adres op postcode en huisnummer, de server accepteert alleen de BAG-tekst.
- **Privacy** op de klantkaart: gegevens exporteren (Excel) en persoonsgegevens wissen (beheerder, naam en wachtwoord), met `PersonDataSource` als uitbreidingspunt voor andere domeinen. Migratie 0112 (`anonymized_at`).
- **Overname uit de oude database**: `php artisan klanten:import-oud` (proefrun met `--dry-run`).
- Besluiten in ADR 0023. Zeven routes staan op `omgezet` in de omzetlijst.

## Wat nog niet
- De klantkeuze in offertes en werkorders en "bekijken als klant" (nawerk golf 4).
- Facturen en andere domeinen moeten zich nog aanmelden als `PersonDataSource`; tot dan blokkeert niets het wissen van een klant met facturen in de oude stack (die loopt nog in `hub/`).
- Een proefrun van de overname tegen echte data.
- De backendtests en PHPStan zijn lokaal niet gedraaid (composer kan hier geen pakketten ophalen); CI is de beoordeling.

## Keuzes van de bouwer
- Geen spreadsheetbibliotheek maar een eigen zlib-zip en xlsx-lezer, omdat `ext-zip` ontbreekt in de image (ADR 0023).
- Bulk zonder verwijderen; import zonder VIES-controle per regel.
- Buitenlands adres alleen voor zakelijk met geldig buitenlands btw-nummer.

## Handwerk voor de eigenaar
- Geen. Bij de cutover: `klanten:import-oud` eerst met `--dry-run` draaien en de aantallen controleren.
