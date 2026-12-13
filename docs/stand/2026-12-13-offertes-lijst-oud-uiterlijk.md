# Offertesoverzicht gelijk aan de oude app (2026-12-13)

- Backend: `ListQuotesController` geeft `stats` (open/akkoord, excl. btw, over de gefilterde set); `archive` en `all` als queryparameters (zonder `all` blijft alles zichtbaar, zoals voorheen).
- Frontend: `OffertesView` herbouwd met `SalesStats`; `createQuoteFromPlan` (`POST /api/quotes/from-plan`); `?plan=` vanuit de planner maakt de offerte en opent hem.
- Open: kolomkoppen sorteerbaar, Excel-kolommen per kolom nalopen.
- Tests: vitest offertes, PHPUnit Quotes, layout en axe op 1440 en 375 groen.
