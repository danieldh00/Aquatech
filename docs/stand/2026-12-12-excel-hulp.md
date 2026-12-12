# Stand 2026-12-12: Excel-hulp

## Wat er staat
- `backend/app/Support/Excel/` met `XlsxWriter` en `XlsxReader`, zonder dependency of extensie (ADR 0040). Unit-tests in `tests/Unit/Support/XlsxTest.php`.
- Bedoeld voor Import/export van artikelen, de prijslijst van leveranciers (Inkoop) en de voorraadtelling.

## Wat nog niet
- Datumcellen als datum, meerdere bladen lezen, `.xls`.

## Keuzes van de bouwer
- ADR 0040.

## Handwerk voor de eigenaar
- Geen.
