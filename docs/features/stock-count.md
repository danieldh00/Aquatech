# Telling
Staff freeze a count list, count blind per location (also in the orderpick app), review differences and close the count to book them.
Where: frontend/src/views/voorraad/TellingView.vue, frontend/src/views/orderpick/OrderpickCountView.vue, backend/app/Domains/StockCounts/
ADR: 0030

## Takeover (TAK-0098)
`tellingen:import-oud --auto` takes counts, lines and entries from the old app (same ids, rerunnable, runs once per start via `stockCountImport`). Where: backend/app/Domains/StockCounts/LegacyStockCountImport.php.
