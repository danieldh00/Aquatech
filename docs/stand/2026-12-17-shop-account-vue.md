# Stand 2026-12-17: inloggen en Mijn account in Vue (Melding: TAK-0168)
- Step 8 of the shop rollout (ADR 0154): login, register, password, e-mail confirmation, Mijn account, project lists, quotes and Mijn bestellingen behind switch `shopVueAccount` (default off), preview on `/test/<address>`.
- Measured in the sandbox (old app + new stack, logged-in shop customer): 0 differing pixels on 60 pairs (15 pages x 1440/375, real address and /test/). TTFB old ~4.4 ms vs new ~16-33 ms. No Lighthouse gate: the pages are noindex (owner).
- Tests: 48 DOM-equality scenarios + behaviour tests (vitest), view model test (hub), 7 Laravel feature tests, smoke checks (switch off reaches old app unchanged, POST body intact, intercept directives).
- Also (TAK-0170): customers no longer get buttons into the app on Mijn account.
- Next: Mijn profiel as a shop page (needs owner approval: shop-accounts.js is frozen), contact/groothandel/btw/checkout (other thread).
