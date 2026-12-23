# Planning
A day, week and month agenda with installers as columns where work orders are dragged to a time; the customer gets a link to confirm or propose another time.
Where: frontend/src/views/werkorders/PlanningView.vue, frontend/src/views/werkorders/AfspraakView.vue, frontend/src/views/werkorders/planningGrid.ts, backend/app/Domains/WorkOrders/Appointments.php, backend/app/Domains/WorkOrders/Http/ScheduleWorkOrderController.php
ADR: 0081
Dropping or tapping on the row "Geen tijd" plans the day without a time, and quick browsing always ends on the last chosen period (Melding: TAK-0390).
