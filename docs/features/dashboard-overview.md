# Overzicht (dashboard)
The start page with the blocks a user's role may see: KPI's (admins choose which key figures show, in which period), open tasks, news, own plans and today's work.
Where: frontend/src/views/HomeView.vue, frontend/src/views/dashboard/KpiBlok.vue, frontend/src/views/dashboard/TakenBlok.vue, frontend/src/views/dashboard/, frontend/src/views/dashboard/KpiInstellingenView.vue
ADR: 0119
Open tasks (backend/app/Domains/Dashboard/OpenTasks.php) include "Aanbetalingsfacturen versturen": final deposit invoices that were never sent, not paid and not credited (right facturen, TAK-0129).
