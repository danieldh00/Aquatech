# AI-koppeling / MCP-server (backend/src/mcp)

Only the rules for this folder; on conflict the root `CLAUDE.md` wins. The full memory is in the root `CLAUDE.md` (search "AI-koppeling").

- A new tool gets a scope in `SCOPES` (with the rights of the role), a limit and audit on writes, and writes at most a draft: only what is visible and correctable in the app.
- `userForGrant` checks every request again; a customer may not use the connector. Store tokens only as SHA-256.
- Read tools return no internal fields (`note`, `internalNote`, cost price) and show per part only what the role may.
- A new MCP report = a kind in `REPORT_RIGHTS` with its right and sheets via `buildWorkbook`; always Excel, never CSV and never a link that works without login.
- Unclear input: `terugvragen` instead of guessing.
