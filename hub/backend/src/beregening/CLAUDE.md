# Beregening: planner-backend, herkenning, bibliotheek (backend/src/beregening)

Only the rules for this folder; on conflict the root `CLAUDE.md` wins. The planner core is in `hub/frontend/beregening/js/`; the full memory is in the root `CLAUDE.md` (search by term).

- Recognizing a plan: one AI call with a fixed outcome per image+model+`PROMPT_VERSION`; cost limited with `aiDailyLimit`/`aiHourlyPerIp`. Every tenant uses its own AI key; never a Claude subscription for AI in the app. Tests mock the API.
- Different cell grid when learning: raise `FEATURE_VERSION` in `localrecog.js` AND `recognitions.js`.
- A new planner calculation via MCP uses `plan-builder.js` (own vm sandbox, worker thread with limit), never a copy of the calculation core.
- The planner core is DOM-free and loaded in sandboxes: every page/sandbox loads `sprinklerlib.js` before `catalog.js`. New article codes in `bom.js` via `add()`.
- Submitting a drawing is public: limit per IP and tenant, honeypot and captcha action.
- The storage key `aquatech-beregeningsplanner-v1` never changes.
