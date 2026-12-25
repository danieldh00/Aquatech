# ADR 0179: AI models and the recognition prompt

Status: accepted (2026-12-25). Melding: TAK-0497. Changes ADR 0078 on one point: the prompt and schema of plan recognition are no longer
the literal ones of the old app.

## Context
The owner wants the newest AI models in the app, the newest large one as the default, and the prompt of the planner improved for it.
The old prompt contradicted itself (elements only when drawn, but always place a water connection) and forced a scale even when a drawing
has nothing to measure, so the answer had to invent one.

## Decision
1. **The default follows the newest generation; an own choice stays.** `AiModels::DEFAULT` and `LIGHT` count only for an organisation
   that stored no choice. Older selectable models stay in the list until the service stops offering them. No migration.
2. **The prompt says what the answer is used for, one rule per subject, and gives every case a place in the schema.** `scale` may be null and
   `scale_ratio` holds a ratio 1:N. A water connection that is not drawn is one explicit proposal on the house wall.
3. **Effort is set on every call** (`medium`), because its default differs per model.
4. **An answer that never fitted the schema is not used** (`schema_enforcement_failed`): the user gets the message to try again. No automatic
   second call: it costs money again and does not fit in the time nginx gives.
5. **A price can depend on the length of the prompt** (`AiModels::LONG_PROMPT`), so the AI costs stay right for long PDFs.

## Consequences
- Drawings recognised before are read again once (new prompt version), which costs one recognition each when someone asks for it.
- An organisation with zero data retention at the AI service must choose an older model.
- The quality of the new prompt is only visible with a real key and real drawings; compare a few known drawings after the update.
