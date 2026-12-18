# Parity run part 5: valid-payload round-trips

Throwaway scripts of the 5 parallel agents of part 5 (2026-12-16). They need the sandbox of `../setup.sh` and run from `/home/user/Aquatech`.
Each script creates, edits and deletes test records on both apps (old app and new stack) and compares stored state, refusals and rights.

| Prefix | Domain |
|---|---|
| `p5s-*` | sales: quotes, work orders, invoices, customers, portal, plans |
| `p5-stock.mjs`, `p5-orderpick.mjs`, `p5-lib.mjs` | articles, suppliers, purchasing, stock counts, orderpick |
| `p5w-*` | webshop orders, users, roles, CMS, settings screens, shop accounts |
| `p5-settings.mjs` and friends (`p5-ai`, `p5-docs*`, `p5-labels`, `p5-prices`, `p5-shop*`, `p5-toggles`, ...) | settings with effect |
| `p5-clicks.mjs`, `p5-sections.mjs`, `p5-act.mjs` | Playwright clicks on the new SPA (needs Vite on :5173) |

Verdict files and gap texts: `pariteit-flowrun/scripts/deel5/` in the project files (`*.json` = `{row id: [verdict, evidence, TAK]}`, `*-gaps.md`).
Several scripts share state (test accounts, shop client, settings): run per domain, not all at once, and expect the 60/min API throttle.
