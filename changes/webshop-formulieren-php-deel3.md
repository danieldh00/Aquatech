---
titel: Afrekenen volledig in de nieuwe webshop
---

## Nieuws
- Een bestelling plaatsen in de webshop werkt nu volledig in de nieuwe webshop: verzendkosten, totalen, adrescontrole, captcha en het plaatsen zelf. Een bestelling wordt nooit twee keer geplaatst, ook niet bij dubbel klikken. Voor klanten verandert er niets.

## Changelog
- Melding: TAK-0181 (part 3, last part). Laravel handles POST /afrekenen/ itself (CheckoutFormController) instead of forwarding it to the old storefront: same order of checks, texts, statuses, limits, redirects and cookies; placing goes through OrderPlacer with an idempotency key.
- New Webshop/Checkout (ShippingQuote, CheckoutTotals, CheckoutCarts, CheckoutFields, CheckoutView): PHP port of the storefront's shipping quote and order totals, incl. shipping classes and Waddeneilanden; proven equal to the storefront on 200 generated carts (scripts/omzetting/pariteit/afrekenen.mjs + Pariteit/AfrekenenTest).
- The checkout page shows the shipping options and totals worked out in PHP, so the shown total is the checked total.
- PdfRebuildTest: deeply nested objects are refused without exhausting the stack.
