# Questions of the planner in the app's own dialog (TAK-0453)

- Done: the nine browser questions of the Beregeningsplanner and the link address in the page editor (Beheer > Webshop-inhoud) use the shared dialog. New `askText` next to `askConfirm`; lint rule `no-alert` keeps browser windows out of `src/`; for the JavaScript of the planner, which ESLint skips, `browser-dialogs.spec.ts` does.
- Behaviour kept, with one safer choice: closing the question "Plan is ergens anders gewijzigd" keeps the own version as a copy. Before, closing it dropped the own changes.
- This closes the open point of TAK-0442.
- Tests: `frontend/e2e/planner-saving.spec.ts`, `frontend/e2e/one-style.spec.ts`, `ask-confirm.spec.ts`.
