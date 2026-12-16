---
titel: Eigen eenheden en inkoopdocumenten uit de oude app
---

## Nieuws
- [voorraad] Eigen eenheden uit de oude app die nog bij geen artikel hoorden (zoals "big bag") staan nu ook in Artikelen > Eenheden.
- [voorraad] De bewaarde leveranciers-PDF bij een inkooporder en de fabrikantnaam en opmerking per regel komen nu mee uit de oude app.

## Changelog
- Takeover (TAK-0098): `artikelen:import-oud` also reads old `stock_units` (own units no article uses yet); `--auto` takes the units once more on an installation that already ran the step (`units_retried_at`).
- `inkoop:import-oud --auto` runs `LegacyPurchaseOrderExtras` once after the orders (`purchaseExtrasImport`): old `purchase_order_documents` (opened with LEGACY_MASTER_KEY_FILE, same id, one per order here, waits for the key) and `supplier_product_name`/`supplier_note` of lines that are still empty here.
- Stock layers: only open layers (remaining > 0) are taken over by design (ADR 0037); the parity difference 44 | 43 is a used-up layer.
