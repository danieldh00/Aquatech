---
description: Proactive structural review (type checking, architecture, data, tests, CI, security, management). Read-only, delivers an Excel in doorlichting/.
---

# Structuurcheck

Goal: spot structural engineering gaps yourself before the user asks. Answer in English, short and businesslike.

## When
- On request (`/structuurcheck`) and at every big milestone (release with migrations, new module, before go-live).
- Raise unasked as soon as the project clearly grows (many source files, files above ~1500 lines, new migrations, multiple tenants, go-live in sight).

## Method
1. Read only, change no code.
2. Per topic, check in the code what already exists:
   - Type checking: TypeScript, or JSDoc + `// @ts-check` + `tsc --noEmit` in CI.
   - Architecture: module boundaries, files that are too big, duplication.
   - Data: migrations, constraints/FKs, tenant isolation/RLS, indexes.
   - Tests: unit, integration, e2e, coverage of critical flows.
   - CI gates: lint, typecheck, CodeQL, dependency audit, required reviews.
   - Security: secrets, secret scanning, authentication/authorization, input validation.
   - Management: logging, error reporting, monitoring, backup with restore test, deploy and rollback.
   - Dependencies: Renovate/Dependabot, outdated packages.
   - Documentation: README, architecture notes, runbooks.
3. Follow the decision ladder and the decisions in `CLAUDE.md`: must it exist, does it exist already, can the standard library or the platform do it, can an existing dependency do it? Only then something new. No rewrites or framework switches if a stepwise approach suffices. Do not propose rejected choices again (e.g. Vue, staging, SQLite).

## Delivery
- Excel (`.xlsx`, never CSV) in the folder `doorlichting/` of the project files (`/mnt/project-files/doorlichting/`, never in the repo) with per item: name, current situation, risk, advice, effort (S/M/L), priority, before go-live yes/no.
- In chat: top 5 with one sentence per item, and the question which should be picked up.
