# ADR 0115: Kopie van de serverback-ups op Google Drive en de controle daarvan

**Status:** geldig · **Besluit van:** Daniël (projectregel: optioneel een kopie op Google Drive, ADR 0017) en de bouwer (uitwerking) · **Vult aan:** ADR 0114 (serverback-ups zichtbaar), ADR 0059 (uitgang), ADR 0085 (instellingen overnemen)

## Aanleiding
De oude app kopieerde zijn eigen back-ups naar Google Drive en had een wekelijkse "hersteltest Drive". In de nieuwe stack
zijn de back-ups serverdumps (ADR 0114); de kopie en de controle moeten mee, instelbaar in de app.

## Besluit
- **Eigen Google-app per installatie**, OAuth 2 met scope `drive.file` (de app ziet alleen bestanden die hij zelf maakte),
  `access_type=offline`, `prompt=consent`, `state` eenmalig en gebonden aan de gebruiker. Instellen en verbinden in
  Beheer > Systeem > Back-ups, sectie Google Drive (`DriveSection.vue`; sinds TAK-0316, eerder Beheer > Koppelingen); Google stuurt terug naar de SPA-pagina
  `/app/beheer/koppelingen/google-drive/terug`, die code en state aan `POST /api/admin/backups/drive/callback` geeft.
  Alles alleen met recht `beheer`.
- **Opslag**: `backupDrive` (client-id, terugkeeradres, map, bewaartermijn, aan/uit), `backupDriveSecrets` (client secret en
  refresh token, versleuteld), `backupDriveState` (map-id, account, laatste uitkomst, logboek van 50 regels, geüploade
  bestanden) en `backupDriveCheck` (schema en de laatste 12 controles). Allemaal interne instellingen; het secret en het
  token gaan nooit naar de frontend, het log of de audit.
- **Kopiëren** (`DriveBackup`): elk uur (scheduler `backups-drive-kopie`) en met *Nu uploaden* (job). Alleen de nieuwste
  drie dumps die nog niet op Drive staan, resumable upload als stroom, daarna opruimen op Drive wat ouder is dan de
  bewaartermijn (op bestandsnaam, nooit de nieuwste drie). Eén ronde tegelijk (lock); na een fout 15 minuten wachten,
  met de knop meteen. Een 401 geeft één keer een vers token; daarna `needs_reconnect` en de melding "opnieuw verbinden".
  Verbreken trekt het token in bij Google; de bestanden op Drive blijven staan.
- **Controle van de Drive-kopie** (`DriveCheck`, vervangt de hersteltest Drive): op het ingestelde schema (standaard zondag
  04:30, `tick()` elk kwartier) en met *Nu controleren*: de nieuwste kopieën downloaden als stroom naar een tijdelijke map
  (altijd opgeruimd), grootte en SHA-256 vergelijken met de dump op de server. Uitslag `geslaagd`, `waarschuwing` (lokale
  dump al opgeruimd) of `mislukt`; historie van 12. Een echte terugzet-proef in een wegwerpdatabase doet de server zelf.
- **Uitgang**: `accounts.google.com`, `oauth2.googleapis.com` en `www.googleapis.com` op de `uitgang`-lijst
  (`ops/docker/web/egress.conf` en de aliassen in `ops/compose.yaml`). De proefomgeving krijgt ze niet.
- **Overname** uit de oude app (`LegacySettingsImport`, `DriveSettings::takeOver`): `backupDrive`, de twee geheimen,
  `backupDriveState` (map, account), `backupKeepDays` (wordt de bewaartermijn op Drive) en `driveRestoreTest` (wordt het
  schema van de controle; oude uitslagen niet). Het refresh token komt mee; omdat het terugkeeradres verandert, zet de
  overname `redirect_changed` en toont het scherm welk adres in de Google Cloud Console moet.

## Gevolgen
- Oude en nieuwe app gebruiken na de overname dezelfde Google-app en hetzelfde token: verbreken in één van beide trekt de
  toestemming voor allebei in. Na de overstap de Drive-kopie in de oude app uitzetten.
- De beheerder zet het nieuwe terugkeeradres bij de Google-app; zonder dat werkt alleen opnieuw verbinden niet.
- Geen migratie: alles staat in `settings` (de Drive-kopie gebruikt geen nummer uit blok 0600-0619; de bewaking wel, ADR 0116).
