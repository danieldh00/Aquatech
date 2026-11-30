---
titel: WAL-archivering inrichten werkt weer
---

## Nieuws
- De inrichting van de WAL-archivering (servertaak 024) liep vast op één databaseopdracht; dat is verholpen.
## Changelog
- `wal-setup.sh`: elke `ALTER SYSTEM` in een eigen `psql -c` (meerdere in één aanroep vormen één transactie, wat PostgreSQL weigert); ook het terugdraaien wist de instellingen nu echt. De nagebootste docker in de test weigert dit nu net als PostgreSQL.
