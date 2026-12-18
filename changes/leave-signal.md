---
titel: Prijsoverzicht stopt met laden als je het scherm verlaat
---

## Changelog
Opruiming zonder gedragsverandering (TAK-0193): composable `useLeaveSignal` (AbortSignal die afgaat bij verlaten van het scherm) en `isAbortError`; eerste gebruik in Prijsfactor (`fetchPriceOverview(client, signal)`). ArticleSuppliers-verpakkingsrijen kregen een stabiele key in PR 1122.
