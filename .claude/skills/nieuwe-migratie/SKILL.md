---
name: nieuwe-migratie
description: NIEUWE stack (backend/, Laravel). Maak een databasemigratie volgens de regels (nummer per domein, uuid, timestamptz, centen, tenant_id). Voor hub/ gebruik je /migratie-toevoegen.
---

# Nieuwe migratie (nieuwe stack)

Alleen voor `backend/` (Laravel). Een migratie voor de bestaande app in `hub/` (`PG_MIGRATIONS`) gaat via
`/migratie-toevoegen`.

1. Nummer: elk domein heeft een eigen nummerreeks. Zoek in `docs/omzetting/migratienummers.md` het blok van
   je domein en neem het eerstvolgende vrije nummer daarin (vier cijfers). Staat je domein er niet in, stem
   dan eerst af; neem nooit een nummer uit het blok van een ander domein.
2. Maak `backend/database/migrations/NNNN_<omschrijving_in_snake_case>.php`. Wijzig nooit een migratie die
   al op `master` staat (de vangrail `applied-migrations` blokkeert dat); maak een nieuwe.
3. Schrijf de migratie met deze regels:
   - `$table->uuid('id')->primary();` en in het model `use HasUuids;`
   - **elke domeintabel heeft `tenant_id`** (`foreignUuid('tenant_id')`, met een index die met `tenant_id`
     begint) en het model gebruikt de trait `BelongsToTenant`; een tabel zonder `tenant_id` leg je uit in de PR
   - tijden: `timestampTz(...)`, `timestampsTz()`; opgeslagen in UTC, getoond in Europe/Amsterdam
   - geld: `bigInteger('<naam>_cents')`, nooit float of decimal
   - foreign keys met `foreignUuid(...)->constrained()` en een bewuste `onDelete`
   - indexen op kolommen waarop gefilterd of gesorteerd wordt (`tenant_id` vooraan)
   - een werkende `down()`
   - achterwaarts compatibel met de vorige versie (eerst toevoegen, later pas verwijderen): een kolom of tabel
     weghalen of hernoemen gaat in twee PR's; een nieuwe kolom is nullable of heeft een default
4. Werk `backend/database/laatste-migratie.txt` bij als jouw nummer het hoogste is. `docs/omzetting/migratienummers.md`
   bevat alleen de blokken en wordt niet per migratie bijgewerkt.
5. Draai `cd backend && php artisan test --filter='MigrationNumberingTest|DatabaseConventionsTest'` en daarna
   de tests van je domein.
6. Rond af met `/pr-afronden` (fragment in `changes/`, standbestand in `docs/stand/`).
