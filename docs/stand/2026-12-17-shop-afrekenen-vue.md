# Stand 2026-12-17: afrekenen, bestelpagina en planner-aanmelding in Vue (Melding: TAK-0179)
- Last pages of the shop rollout (ADR 0154): checkout `/afrekenen/` and order page `/bestelling/<id>/` behind switch `shopVueCheckout` (default on), planner sign-up `/planner/?account=1` behind `shopVueAccount`; previews under `/test/`.
- New: shop forms (checkout, guest account, return, withdraw, packing slip upload, planner sign-up) are handed on by Laravel to the old handler at `/__shop-vm/<address>`; nginx `@shop_form` without error interception, so a POST is never sent twice.
- Measured in the sandbox (old app + new stack, real addresses): 0 differing pixels on 12 pairs (checkout wall and customer form, order thank-you and order page, guest without access, planner; 1440/375), TTFB median old 3.6-3.8 ms vs new 9.2-10.7 ms. Placing an order end to end through Laravel works (re-render with 400, cross-site 403, 303 to the order page); the background total refresh of afrekenen.js behaves the same on old and new. No Lighthouse gate (noindex pages).
- Fixed (old page had it too, TAK-0180): the checkout form was 460-530 px wide at 375 px; `.address-lookup` columns now `minmax(0, 1fr)`.
- Tests: 51 DOM-equality scenarios + behaviour tests (vitest), 5 hub tests on the internal addresses, 17 Laravel feature tests, smoke checks.
- Inventory: 586 rows; checkout, order and planner rows proven.
- Also via Laravel: payment redirect betalen/ and factuur.pdf (no fallback). Still old: POST /winkelwagen/planner. The handler logic of all forms still lives in the old storefront (Laravel forwards).
