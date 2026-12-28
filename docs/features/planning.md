# Planning
A day, week and month agenda with installers as columns where work orders are dragged to a time; the customer gets a link to confirm or propose another time.
Where: frontend/src/views/werkorders/PlanningView.vue, frontend/src/views/werkorders/AfspraakView.vue, frontend/src/views/werkorders/planningGrid.ts, backend/app/Domains/WorkOrders/Appointments.php, backend/app/Domains/WorkOrders/Http/ScheduleWorkOrderController.php
ADR: 0081
Dropping or tapping on the row "Geen tijd" plans the day without a time, and quick browsing always ends on the last chosen period (Melding: TAK-0390).
Dragging (Melding: TAK-0534): a job of several days moves by the day it was picked up on (`movedStart`), and with the filter on one installer a job without anybody becomes his. The customer only answers for the moment on the appointment page: when it moved in the meantime the server answers 409 `moment_changed` and the page shows the new moment.
