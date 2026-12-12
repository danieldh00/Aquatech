# ADR 0011: Tenancy als tussenvorm: `tenant_id` en één organisatie

**Status:** geldig · **Besluit van:** Daniël, 2026-12-12

## Besluit
Elke domeintabel in de nieuwe stack heeft een kolom `tenant_id`, en elk domeinmodel gebruikt de trait `BelongsToTenant` (globale scope op de modellen). Er is precies één organisatie: één rij in `tenants`.

Niet mee naar de nieuwe stack: Hoofdbeheer, testomgevingen, de organisatiecode bij het inloggen en Uitbesteden.

## Reden
Het datamodel blijft klaar voor meer organisaties zonder dat de omzetting de functies daarvoor nu hoeft mee te nemen. Achteraf een `tenant_id` toevoegen aan elke tabel is veel duurder dan hem vanaf de eerste migratie meenemen.

## Gevolg
- Row-level security in de database komt pas bij een besluit om het als SaaS aan te bieden. Tot dan bewaakt de scope op de modellen de grens.
- Een test bewaakt dat elke domeintabel `tenant_id` heeft (`backend/tests/Feature/Fundament/TenantColumnTest.php`).
- Een query buiten de modellen om (query builder, ruwe SQL) filtert zelf op `tenant_id`.
