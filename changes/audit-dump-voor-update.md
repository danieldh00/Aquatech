---
titel: PostgreSQL-dump vóór elke update en dump-leeftijd bewaken
---

## Nieuws
- Vóór elke update maakt de server nu ook een verse database-dump, zodat terugzetten na een mislukte update met één commando kan. De hersteltest meldt voortaan een te oude dagelijkse back-up. [beheer]

## Changelog
- update.sh draait pg-backup.sh vóór het wisselen (alleen met de eigen PostgreSQL) en stopt de update als dat mislukt; de melding bij "database nieuwer dan de code" verwijst naar `db-local.sh restore` (TE-04).
- restore-test.sh: dump ouder dan 36 uur = waarschuwing, ouder dan 7 dagen = mislukt (TE-03). Servertaak 017.
