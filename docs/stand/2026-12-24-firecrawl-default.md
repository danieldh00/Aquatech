# Firecrawl as default for external research (PR 1255)

- `CLAUDE.md` and `docs/WERKWIJZE.md`: sessions use the Firecrawl connector first for web search, reading pages and other external data, and fall back to other web tools only when it is missing, fails or does not fit.
- Docs only: no app change, no dependency, no release notes.
- After the merge: copy `docs/WERKWIJZE.md` to the project files (`werkwijze/WERKWIJZE.md`).
