# ADR 0084: Nacalculatie per work order

**Status:** replaced by ADR 0170 (2026-12-22) for the calculation and the screen; the source port, module lock and Excel remain · **Decision of:** the builder (advised option, ADR 0018), 2026-12-12 · **Adds to:** ADR 0080, ADR 0070

## Decision
- **Calculation core in PHP** (`WorkOrders\WorkOrderCosting`, a money core belongs in the backend, ADR 0016): port of the old `costing-core.js`, in cents and hundredths. Estimate = the accepted quote (counting lines, with discount), without a quote the steps and planned material of the work order. Actual = registered hours at the average hourly rate of the hour lines of the quote (else the rate in Offertes > Instellingen) plus fixed labour items, and used material at the quote price (else the sale price). Costs = hours × cost per hour + usage × purchase price; unknown does not count and gives a warning.
- **Revenue**: final and paid invoices of the work order (credit notes negative), plus the deposit invoices of the quote once the work order itself has a final invoice; before that the quote (net), without a quote an estimate.
- **Quotes supplies the data** through `QuoteSource::forCosting` (same boundary as ADR 0080); Work orders does not read the quote tables.
- **Routes** `GET /api/workorders/{id}/costing` and `…/costing.xlsx` with rights `werkorders` + `nacalculatie`, limit 60/min, `no-store`. Because purchase prices are in it, the module Nacalculatie also closes reading (409 `module_off`). Excel comes from the server (`XlsxWriter`), export in the audit log (`nacalculatie_export`).
- **Hourly rate of the work order invoice**: `WorkOrderInvoicer` reads the rate from `quoting.hourly_rate_cents` (Offertes > Instellingen) instead of the old `quoteProfile.hourlyRate`, so invoice and nacalculatie use the same rate.
- **Screen**: card *Nacalculatie* on the work order, own chunk (`defineAsyncComponent`), only with right and module, not in the offline copy.

## Not in this step
Margin in the quote editor (old `/api/quote-costs`): belongs to Quotes.
