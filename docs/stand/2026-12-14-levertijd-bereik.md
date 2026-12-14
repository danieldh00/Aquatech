# Status: lead time of a supplier as a range

Melding: TAK-0038, new stack. Migration 0171 adds `article_suppliers.lead_days_min`; `lead_days` stays the upper bound, so delivery terms and the webshop keep using the maximum. API, Zod schema and the Leveranciers card take and show "50-60" or "50". The legacy import copies `lead_days_min` when the old database has the column.
Not built: expected delivery on the purchase order as a date range (the order does not use the supplier lead time).
