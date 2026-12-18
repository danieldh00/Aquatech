# Plannen
Users list, open, review and approve their plans; admins see the history of changes per plan.
Where: frontend/src/views/planner/PlannenView.vue, frontend/src/views/AanvragenView.vue, backend/app/Domains/Planner/Http/
ADR: 0076
A customer account also sees the plans of its customer card (`customer_id`, as the old app's plans were taken over), in the list and when opening, saving, offering for review or deleting (TAK-0121).
