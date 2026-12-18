# 2026-12-16: portal melding with photo, retry, 375 px (TAK-0122)

- Done: create response read back from the database (schema break fixed), retry without a second melding (vitest), portal grid and samenvoegen table no longer overflow at 375 px (measured with Playwright on mocks: portal 885 -> 375 px, samenvoegen 609 -> 375 px). e2e mock customer has 2FA on, so the screen check measures the portal itself.
- Not reproduced: the planner page (/app/beregening/) 11-15 px overflow from the parity run; with mocks it fits at 375 px. Needs real data to pin.
