# ADR 0002: Alleen PostgreSQL

**Status:** geldig · **Besluit van:** Daniël, 2026-11-19

## Besluit
PostgreSQL is de enige database; SQLite is volledig verwijderd, ook uit de tests.

## Reden
Eén SQL-dialect, echte RLS per tenant, geen dubbel onderhoud.

## Gevolg
Zonder `DATABASE_URL` start de app niet. Tests vragen `TEST_DATABASE_URL`.
