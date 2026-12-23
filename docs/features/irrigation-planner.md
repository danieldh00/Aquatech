# Beregeningsplanner
Draw a garden, place sprinklers, split zones and get a bill of materials and quote lines, calculated in the browser.
Where: frontend/src/planner/, frontend/public/beregening/, backend/app/Domains/Planner/PlanKernel.php
The page has no sidebar: the button "Menu" in the top bar opens the main menu as a panel over the drawing (frontend/src/planner/nav.ts, Melding: TAK-0352). While it is open its keys do not reach the drawing.
ADR: 0075, 0076, 0077

Saving (Melding: TAK-0384): the background drawing is part of the stored plan (`PlanBackground`: an embedded image plus position and scale). Every plan has a `revision` (migration 0661); a save or review sends the revision it started from and gets 409 `plan_changed` when someone else saved in between. The planner then asks which version to keep, and opening never replaces a newer server version with an older local copy. Undo and redo are saved, history belongs to one plan, and a failed save is shown and stops a quote or approval that would use the old version. Looking through an approved plan does not withdraw the approval; changing it does.
Head placement by the simulation (`kern/simulation.js`) runs in the browser and in the server kernel alike, so a plan made through the AI connection gets as many heads as the same plan drawn by hand. Tests: `frontend/e2e/planner-saving.spec.ts`, `PlanApiTest`.
Switching plans (Melding: TAK-0448): new project, another plan, a file, a copy or the example first waits for the open changes to be saved (at most 10 seconds, without the time someone reads the conflict question). When that fails the planner asks whether to go on without them; "Annuleren" stays on the drawing. A plan opened from the list first gets the unsaved draft of this browser saved.
