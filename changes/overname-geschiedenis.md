---
titel: Plangeschiedenis, AI-gebruik en auditlog uit de oude app
---

## Nieuws
- [beheer] De geschiedenis per plan, het AI-gebruik (AI-kosten en daglimiet) en het auditlog uit de oude app staan nu ook in de nieuwe app. Oude auditregels herken je aan `oud.` voor de naam.

## Changelog
- Takeover (TAK-0098): new step `historie:import-oud` (entrypoint after `import:nieuws`, `historyImport`, Beheer > Overname step "historie") copies old `history` to `plan_history`, `ai_usage` and `audit` to `audit_log` with the same ids; idempotent by id. Staff matched on e-mail, customers stay without user; old audit actions as `oud.<action>`, nested detail flattened to JSON text.
- Takeover: the stock count step now records its failure under its own step key `tellingen`.
