# Offertes en facturen: sorteren op kolomkop (13-12-2026)

- API `GET /api/quotes` en `GET /api/invoices` nemen `sort` (vaste lijst per overzicht, `ListQuotesRequest::SORTS`, `ListInvoicesRequest::SORTS`) en `dir` (`asc`|`desc`). Een onbekende kolom geeft 422. Standaard blijft nieuwste eerst; lege waarden (concept zonder nummer) staan altijd onderaan.
- Frontend: `UiTable` met `v-model:sort` in `OffertesView` en `FacturenView`; een nieuwe keuze laadt vanaf pagina 1.
- Sortering gebeurt op de server omdat de lijsten per pagina geladen worden.
- Tests: `QuotesTest`, `InvoicesTest`, `Offertes.spec.ts`.
