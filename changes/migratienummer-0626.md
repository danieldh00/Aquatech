---
titel: Dubbel migratienummer opgelost
---

## Changelog
- Migration `0624_add_milestones_and_events_to_purchase_orders` renamed to `0626_…`: it shared number 0624 with `0624_create_sales_shipments_tables` (two PRs merged at the same time), which fails `MigrationNumberingTest`. Every step now checks whether the columns and table already exist, so an installation that ran it under the old name skips it. Melding: TAK-0036.
