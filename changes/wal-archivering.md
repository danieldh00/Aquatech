---
titel: Herstel tot op een moment (WAL-archivering)
---

## Nieuws
- [beheer] De database wordt nu continu gearchiveerd: bij een ernstige fout is herstel tot op ongeveer 5 minuten nauwkeurig mogelijk in plaats van tot de nachtelijke back-up. De bewaking meldt als dat niet goed gaat.

## Changelog
- WAL-archivering (H-04): `compose.wal.yml`, `deploy/apps01/wal/` (`wal-setup.sh`, `wal-backup.sh`, `pitr-restore.sh`, systemd-timers) en servertaak 024; dagelijkse versleutelde basisback-up, wekelijkse herstelproef in een wegwerpdatabase en `db-local.sh restore-pitr`.
- `platform/wal-archive.js` leest de statusbestanden; nieuwe bewakingscontrole `wal-archivering`.
