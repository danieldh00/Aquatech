---
titel: Herstelproef tot op een moment werkt weer
---

## Changelog
- `deploy/apps01/wal/pitr-restore.sh test` (Melding: TAK-0204): de wegwerpdatabase start met `hot_standby=off`. Met hot standby aan breekt PostgreSQL het herstel af omdat `max_connections` (10) lager is dan op productie (60): "recovery aborted because of insufficient parameter settings". Lokaal nagespeeld met PostgreSQL 16 (aan: afgebroken, uit: hersteld en gepromoveerd).
- Bij een mislukt herstel toont de melding nu de FATAL/DETAIL-regels in plaats van de laatste afsluitregels, en "stopte tijdens het herstel" in plaats van "niet klaar binnen 15 minuten" als de container al gestopt is.
