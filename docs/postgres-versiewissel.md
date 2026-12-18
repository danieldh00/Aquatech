# PostgreSQL-versiewissel (H-22)

Productie draait PostgreSQL 17 in een eigen container naast de app (`deploy/apps01/compose.localdb.yml`). Renovate houdt de hoofdversie vast op minder dan 18. Een hoofdversiewissel is een geplande operatie, bij voorkeur samen met de verhuizing naar de VPS.

## Voorbereiding (bij elke wissel)
1. Lees de release notes van de nieuwe versie; controleer extensies, `COLLATE "C"` en de RLS-instellingen.
2. **Proefrun op de hersteltest-infrastructuur:** zet de nieuwste `pg_dump` terug in een wegwerp-postgres van de nieuwe versie (zoals `restore-test.sh`, image tijdelijk aanpassen) en draai de app-controle erop. Alleen doorgaan als de tellingen en de app-controle slagen.
3. Draai de migratie-proefrun (`migration-dry-run.sh`) tegen de nieuwe versie.
4. Controleer de WAL-archivering (`compose.wal.yml`, `wal-backup.sh`): een nieuwe hoofdversie begint een nieuw archief; bewaar het oude basisbackup tot het nieuwe slaagt.

## Uitvoering (dump en restore, aanbevolen)
Voor deze omvang is dump/restore eenvoudiger en veiliger dan `pg_upgrade`.
1. Vooraankondiging in de shop; kies het uitrolvenster (nacht).
2. Onderhoudsmodus aan, laatste back-up (`pve/db-local.sh backup`).
3. App stoppen, nieuwe container (nieuwe versie, lege `pgdata`) starten, `pve/db-local.sh restore` van de verse dump.
4. App starten met de runtimerol (servertaak 021), controleren: Bewaking, rooktest, een testbestelling.
5. Oude `pgdata` bewaren (`pgdata.voor-upgrade-<datum>`) tot het nieuwe archief en de hersteltest geslaagd zijn.

## Terugdraaien
Oude container en `pgdata` terugzetten; sinds de dump bijgekomen gegevens zijn dan weg, dus houd de onderhoudsmodus aan tot de controles slagen.

## Afvinklijst
Pas na de planning omzetten in een servertaak (`AGENTS.md`); tot dan is dit het draaiboek.

## Nieuwe stack (`ops/`, sinds 2026-12-14 live)
Productie draait PostgreSQL 17 uit `ops/compose.db.yaml` (geheugenlimiet 1 g, geen poort naar buiten). De regels hierboven gelden zinvol door; de stappen zijn anders:
1. **Proefrun:** zet de nieuwste back-up terug in een wegwerpdatabase van de nieuwe versie met de hersteltest van de nieuwe stack (`ops/servertaken/0007-hersteltest-back-up.sh`, image tijdelijk aanpassen) en laat de app-controle slagen. Draai ook `php artisan migrate` één keer op die kopie (de migratie-proefrun van `0002-stack-bijwerken.sh`).
2. **Uitvoering:** dump/restore, niet `pg_upgrade`. Onderhoudsmodus aan, verse volledige back-up (`ops/servertaken/0009-back-ups-beheren.sh`), nieuwe containerversie met lege data starten, terugzetten, app starten met de runtimerol (`app`, nooit `app_migrate`) en controleren: Bewaking, rooktest, een testbestelling.
3. **Terugdraaien:** oude container en data bewaren tot de hersteltest van de nieuwe versie is geslaagd; nieuwe gegevens sinds de dump gaan dan verloren, dus onderhoudsmodus aanhouden tot de controles slagen.
4. **Let op:** de rollen `app` (DML) en `app_migrate` (DDL) en de RLS-beleidsregels moeten na het terugzetten bestaan; de back-up bewaart rollen niet. De oude app (`hub/`) deelt deze server tot de blokkades in `docs/hub-verwijderen-blokkades.md` zijn opgeheven: wissel dus de hele server, niet één schema.
