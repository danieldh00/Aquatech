---
titel: Klanten in de nieuwe app compleet
---

## Nieuws
- [klanten] Klanten kies je nu per stuk of per pagina en archiveer je in één keer.
- [klanten] Klanten importeer je uit een Excel-bestand: eerst een controle, dan pas opslaan.
- [klanten] Een adres zoek je op met postcode en huisnummer; het wordt bewaard zoals het BAG het schrijft.
- [klanten] Op de klantkaart exporteer je alle gegevens van een klant, en wist een beheerder ze op verzoek.

## Changelog
Klanten, restpunten uit ADR 0022 (ADR 0024): bulkacties (archiveren, terughalen), Excel-import met controle en eigen xlsx-lezer, domein Adres met PDOK-controle (`VerifiedAddress`), privacy-export en anonimiseren (`customers.anonymized_at`, `PersonDataSource`) en `klanten:import-oud` voor de overname uit de oude database. Geen nieuwe dependencies.
