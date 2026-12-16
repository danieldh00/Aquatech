---
titel: Excel-export van retouren en hersteltest
---

## Nieuws
- [beheer] Op de pagina Retouren staat een knop Excel-export: één rij per teruggestuurde regel, met het gekozen statusfilter.
- [beheer] In Beheer > Back-ups kun je de laatste hersteltest als Excel downloaden.

## Changelog
TAK-0071: `GET /api/webshop/returns/export` (status filter, max 5000 retouren) en `GET /api/admin/backups/restore-test/export` (404 zolang de test nooit draaide), beide rechts `beheer`. De export van het prijsfactor-overzicht bestond al (`GET /api/articles/price-overview/export`). De hersteltest bewaart één run (geen historie), dus de export bevat alleen de laatste run.
