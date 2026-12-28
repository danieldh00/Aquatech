# Shipping price incl. VAT charged exactly as entered (Melding: TAK-0567)

Status: PR to develop.

- Cause: the order kept the shipping excl. VAT in whole cents and worked the VAT out again. € 10,00 is € 8,26 + € 1,74, but 21% of € 8,26 is € 1,73, so the customer paid € 9,99. One in six prices is off by a cent, up or down.
- Fix: with private prices the VAT inside the price travels along: `CheckoutTotals` and `CheckoutFormController` give it to `ManualOrders::totals`, which stores it in the existing column `shipping_vat_cents`. No migration.
- An existing order keeps what it was sold for: its stored VAT is the recalculated one, and every later calculation (`OrderEditor`, `OrderRemainder`, invoice, return, refund) reads the stored amount.
- An order change follows the settings only when the shipping cost changes; then the new price is exact too.
- Unchanged: business prices, shipping classes (entered excl. VAT), manual orders of the office (entered excl. VAT), VAT shifted.
- The price incl. VAT of a shipping class is now worked out in whole cents, as the order does (€ 5,50 excl. is € 6,66; in floats checkout would show € 6,65).
- The country guard of an order (`OrderDetailsEditor`) compares the VAT too, so a difference of one cent counts.
- Replaces the remark about € 9,99 in `2026-12-28-webshop-easier-buying-tak0546.md`.
- Tests: `CheckoutMollieFlowTest` (cart, checkout, order, Mollie, invoice, Visma, return and credit note for € 10,00, € 14,95 and a shipping class), `OrderChangeRulesTest` (old and new order, change, dropped rest), `OrderTotalsTest` (every price from € 3,00 to € 20,00).
