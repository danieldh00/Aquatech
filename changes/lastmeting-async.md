---
titel: Dashboard laadt sneller
---

## Nieuws
- [beheer] Het beheerdersdashboard (kengetallen en openstaande taken) laadt vloeiender, ook als er veel tegelijk gebeurt.

## Changelog
Structureel hiaat H-01/H-08 (synchrone databaselaag), eerste stap. Nieuw: `tools/load-measure.js` meet per leesroute de antwoordtijd en de vertraging van de hoofdthread (testdata, Excel-uitvoer, `--pool 0|5` om met en zonder pool te vergelijken). `GET /api/kpis` (alle tegels tegelijk via `db.async`) en `GET /api/tasks` (`workorders.listToSchedule`, `invoices.unsentDeposits`, `webOrders.listUnprocessed` nu async) blokkeren de hoofdthread niet meer. Op de lege testdata daalde de vertraging van de hoofdthread (p99) van 24 naar 13 ms (kpis) en van 38 naar 10 ms (tasks). Meting voor en na: `doorlichting/lastmeting-voor-2026-11-30.xlsx` en `lastmeting-na-2026-11-30.xlsx`.
