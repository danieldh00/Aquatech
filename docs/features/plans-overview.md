# Plannen
Users list, open, review and approve their plans; admins see the history of changes per plan.
One screen, Installatie > Plannen: with `plannen.alle` it shows the plans of everybody. The second entry under Beheer is gone and its address redirects (Melding: TAK-0469).
Where: frontend/src/views/planner/PlannenView.vue, frontend/src/views/AanvragenView.vue, backend/app/Domains/Planner/Http/
ADR: 0076
A customer account also sees the plans of its customer card (`customer_id`, as the old app's plans were taken over), in the list and when opening, saving, offering for review or deleting (TAK-0121).
Reviewing sends the revision the reviewer saw; a plan changed since then answers 409 `plan_changed` and the screen reloads (Melding: TAK-0526).
Deleting a plan only takes it out of the list: a work order still reads its drawing and zones. Erasing it for good is refused (409 `plan_in_use`) while a quote or work order that is not deleted points to it. The nightly cleanup of old drawings has its own rule (drawing-submit.md).
