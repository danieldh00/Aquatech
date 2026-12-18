# Foreign keys to work orders and web orders (TAK-0199)

1. **What is there**
   - Migration `0646_add_foreign_keys_to_work_and_web_orders.php`: keys (DEFERRABLE, `NOT VALID` then `VALIDATE`) on
     `invoices.work_order_id|web_order_id|web_order_shipment_id|web_return_id|web_order_change_id` (SET NULL),
     `stock_reservations.work_order_id|web_order_id` (CASCADE), `stock_movements.work_order_id`, `purchase_orders.web_order_id`,
     `work_orders.quote_id|plan_id` (SET NULL). Orphans are copied to `fk_orphans` (whole row when deleted, old value when emptied), then cleaned; Bewaking check
     `koppelingen-opgeruimd` shows the count (warning 14 days, then info). A deleted reservation had no order, so it held
     stock for nothing: deleting it makes available stock right. `fk_orphans` stays on rollback.
   - `App\Support\Legacy\LegacyLinks`: an importer that runs before the parent writes the link only when the parent is here
     (`keep`); the importer of the parent fills the waiting links from the old schema by row id (`restore`). Called at the end
     of the work order, web order, quote and plan imports. Covers also `invoices.quote_id` and `quotes.plan_id` (keys from 0644,
     which a fresh import in entrypoint order would have broken).
   - `LegacyStockImport::restoreReservations`: reservations whose order was not here wait; the work order and web order
     importers add them. `reservations_waiting` is counted.
   - `tests/Support/OrderRows` (bare work order, web order, shipment, quote and plan rows for fixtures);
     `tests/Feature/Fundament/WorkAndWebOrderForeignKeysTest` for the migration.
2. **Deliberately left**
   - `plan_history.plan_id` stays without key: the history keeps the line of a deleted plan.
   - A quote whose plan id was only in `data.planId` of the old app is not restored later (column only).
   - `SkippedOrderStock::release` stays as a safety net; with the keys it normally frees nothing.
3. **Next** nothing for this melding.
