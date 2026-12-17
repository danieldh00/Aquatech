# Stand 2026-12-17: winkelwagen in Vue (Melding: TAK-0164)
- Step 7 of the shop rollout (ADR 0154): cart page `/winkelwagen/` behind switch `shopVueCart` (default off), preview `/test/winkelwagen/`.
- Measured in the sandbox (old app + new stack): 0 differing pixels on 24 pairs (6 cart states x 1440/375, real address and /test/), Lighthouse equal (100/100/100/66, LCP 0.3 s), TTFB median old 6.6 ms vs new 23.2 ms.
- Tests: 43 DOM-equality scenarios + behaviour tests (vitest), view model test (hub), 7 Laravel feature tests, smoke checks (switch off reaches old app unchanged, POST body intact, intercept directives).
- Inventory: 556 rows, 242 proven on switched pages (43.5%).
- Next: contact, groothandel, btw, checkout/order pages, auth pages, account area as plain Vue SPA.
