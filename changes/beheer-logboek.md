---
titel: Logboek in Beheer
---

## Nieuws
- [beheer] Beheer > Systeem > Logboek toont fouten, trage verzoeken, mislukte taken en bewakingsmeldingen; zoek op foutcode of verzoek-id en exporteer naar Excel.

## Changelog
Logboek (nieuwe app, ADR 0132): tabel `app_logs` (migratie 0602), schrijven via `AppLog` (schoongemaakt: geen geheimen, e-mailadressen of IBAN's) vanuit gerapporteerde uitzonderingen (met foutcode), trage verzoeken (`LOG_SLOW_REQUEST_MS`), mislukte jobs en nieuwe bewakingsincidenten. `GET /api/admin/logs` en `/api/admin/logs.xlsx` met het recht `beheer`; bewaartermijn via `logErrorRetentionDays` (foutregels) en `logRetentionDays` (rest). Scherm Beheer > Systeem > Logboek.
