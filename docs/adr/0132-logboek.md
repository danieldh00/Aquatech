# 0132 Logboek in de nieuwe stack

Status: aangenomen (2026-12-13)

## Besluit
Beheer > Systeem > Logboek bestaat weer, zoals in de oude app. Tabel `app_logs` (migratie 0602): tijdstip, niveau (info, warn, error), bron (`fout`, `traag`, `taak`, `bewaking`), melding (max 500 tekens), foutcode, verzoek-id, duur en een klein gegevensveld.

- Schrijven via `AppLog::record`: nooit in een fout uitmondend (een mislukte log gaat naar het bestandslog) en elke tekst gaat door `MonitoringText::redact`, daarna door een e-mail- en IBAN-filter; sleutels als wachtwoord, token of cookie houden nooit hun waarde.
- Bronnen: gerapporteerde uitzonderingen (met korte foutcode, ook in het bestandslog), verzoeken boven `LOG_SLOW_REQUEST_MS` (standaard 1000, pad zonder id's en querystring), mislukte jobs (`JobFailed`) en nieuwe bewakingsincidenten.
- Bewaartermijn: foutregels na `logErrorRetentionDays`, de rest na `logRetentionDays` (dagelijks, `ErrorRetention`).
- Lezen en Excel-export (`/api/admin/logs`, `/api/admin/logs.xlsx`) alleen met het recht `beheer`.

## Bewust niet
Gebufferd schrijven en samenvoegen van herhalingen (oude app): de nieuwe stack schrijft per regel; de volumes zijn klein. Stilstand van de hoofdthread bestaat niet in PHP.
