# ADR 0114: Serverback-ups zichtbaar in de app

**Status:** geldig · **Besluit van:** Daniël (projectregel: back-ups instelbaar en zichtbaar in de app, ADR 0017) en de bouwer (uitwerking) · **Vult aan:** ADR 0017 (serverback-ups met kopie naar Google Drive), ADR 0095 (overstap naast de oude app)

## Aanleiding
De back-ups zijn serverback-ups (ADR 0017): `pg-backup.sh` van de oude opstelling maakt elke nacht een versleutelde
`pg_dump` per schema (`<schema>-JJJJMMDD-UUMMSS.dump.enc` + `.hmac` + `laatste-geslaagd`). De beheerder moet in de app
kunnen zien of die er zijn en hoe oud de laatste is, zonder dat de app root of Docker krijgt.

## Besluit
- **Alleen-lezen spiegel.** Het oude script zet de map elke run op `0700` en schrijft met `umask 077`; een ACL of groepsrecht
  voor de app houdt dat niet. Daarom kopieert servertaak `ops/servertaken/0005-back-ups-zichtbaar.sh hub-prod` de dumps
  naar `<stack>/backups` (eigenaar root, groep 82 = www-data in de containers, map `0750`, bestanden `0640`), slaat
  symlinks en andere bestanden over en wist wat op de bron verdwenen is. Met `--installeren` komen er systemd-units bij:
  een pad-unit op `laatste-geslaagd` (direct na een geslaagde back-up) en een timer elk uur als vangnet.
- **Mount en configuratie.** `app`, `queue` en `scheduler` krijgen die map als `/backups:ro` met `BACKUP_DIR=/backups`
  (`ops/compose.naast-oud.yaml`); in de app is dat `config('filesystems.server_backups')`. Zonder `BACKUP_DIR` toont het
  scherm dat er niets is ingesteld.
- **Domein `backend/app/Domains/Backups`** (`ServerBackups`): lijst (nieuwste eerst, alleen bestanden die op het naampatroon
  passen, geen symlinks), laatste back-up, ouderdom en de waarschuwing na 36 uur (`STALE_HOURS`). API
  `GET /api/admin/backups` (recht `beheer`), scherm Beheer > Systeem > Back-ups (`BackupsView.vue`).
- **Bewaartermijn (`backupKeepDays`).** De server houdt zijn eigen retentie (het back-upscript ruimt zelf op); de spiegel
  volgt die. De oude instelling bepaalde hoe lang app-back-ups bleven; in de nieuwe stack bepaalt hij alleen nog hoe lang
  een kopie op Google Drive blijft (`backupDrive.keep_days`, ADR 0115). Eén waarde, geen tweede retentie op de server.
- Leesfunctie `BackupStatus::summary()` geeft de stand (server + Drive + controle) voor een latere bewakingscontrole.

## Gevolgen
- De spiegel kost een tweede kopie van de dumps op dezelfde schijf (bij de huidige grootte enkele tientallen MB per dag).
- Het terugzetten per record uit de oude app komt niet mee (ADR 0017); volledig terugzetten blijft een servertaak.
- Na de overstap draait de beheerder één keer servertaak 0005 met `--installeren` (staat in `docs/omzetting/cutover.md`).
- Het nummer 0005 van de servertaak is in deze PR gekozen (volgende vrije in `ops/servertaken/`); bij een conflict met een
  andere thread krijgt de later gemergde taak een nieuw nummer.
