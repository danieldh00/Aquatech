# AI models, recognition prompt and instruction files (TAK-0497)

**Done**
- App: newest AI models selectable, new defaults, prices, effort on every call, `schema_enforcement_failed` handled, "Sleutel testen" uses the chosen model (ADR 0179).
- Planner: prompt and schema of plan recognition rewritten.
- Instruction files (`CLAUDE.md` at every level, `AGENTS.md`, `docs/WERKWIJZE.md`, `docs/AQUATECH-CONTEXT.md`, `.claude/`): outdated rules (removed app, old thread limits, old reply language, old branch) corrected, double rules reduced to one place. No standing decision changed.
- Guard hook: the reminder about a missing fragment compares with `develop`.

**Choices**
- The image size for the AI stays 1568 px: the local recognition works on the same image.

**Open**
- The new prompt is not tested with a real AI key.

**Work for the owner**
- None in the app. An organisation with zero data retention at the AI service must choose an older model.
