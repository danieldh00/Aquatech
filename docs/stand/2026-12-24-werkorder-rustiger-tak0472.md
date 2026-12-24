# Calmer work order screen (TAK-0472)

**Done**
- The work order opens with the next step, customer and planning; every other part is a closed line with a summary (groups Werk, Afronden, Kantoor).
- Shared components `UiFoldGroup` and `UiFoldCard`. Outside a group `UiFoldCard` is a normal card, so the mobile app keeps its look.
- Unsaved input and refused fields show on the closed line; a refused save opens the parts to correct; Opslaan stays in reach at the bottom.

**Choices**
- A crew typed as text counts as staff in "Volgende stap".
- On Gereed the questions about staff, date and steps are skipped. Offline there is no next step.
- "Op Gereed zetten" sets the status and saves in one click.
- The progress bar under the header is gone; the line Werkstappen says how many are done.

**Work for the owner**
- None.
