---
titel: Telling boekt materiaal van werkorders en orders niet meer dubbel af
---

## Nieuws
- [voorraad.inzien, beheer] Een telling houdt nu rekening met materiaal dat al bij een werkorder of order ligt maar nog niet is afgeboekt. In de telling zie je per artikel in de kolom "Uit schap" hoeveel dat is en bij welke werkorder of order.
- [voorraad.inzien, beheer] Registreer het materiaal van lopende werkorders voordat je de telling afsluit. Wat je pas daarna registreert, telt niet meer mee.

## Changelog
Stock count (ADR 0180, Melding: TAK-0520): difference = counted + goods off the shelf but not booked (registered material of work orders without a final nacalculatie,
orders in picking) - expected. Stored per line in `stock_count_lines.off_shelf` (migration 0669), shown in the count screen, statement PDF and report.
