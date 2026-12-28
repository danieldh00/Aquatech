# Overzicht (dashboard)
The start page with the blocks a user's role may see: KPI's (admins choose which key figures show, in which period), open tasks, news, own plans and today's work.
Where: frontend/src/views/HomeView.vue, frontend/src/views/dashboard/KpiBlok.vue, frontend/src/views/dashboard/TakenBlok.vue, frontend/src/views/dashboard/, frontend/src/views/dashboard/KpiInstellingenView.vue
ADR: 0119
Open tasks (backend/app/Domains/Dashboard/OpenTasks.php) include "Aanbetalingsfacturen versturen": final deposit invoices that were never sent, not paid and not credited (right facturen, TAK-0129).
A task only shows to a user who can do it: planning, orders, invoices, purchasing and articles need the right to edit, not only to view (Melding: TAK-0429).
Open tasks for quotes (Melding: TAK-0541): "Akkoord, nog niets mee gedaan" and "Klant vraagt een nieuwe offerte", the one waiting longest first, with `offertes.bewerken`; without `offertes.alle` only the own quotes.
"Verkooporders die wachten op betaling" (Melding: TAK-0544): prepaid orders entered by staff or made from a quote, oldest first, with `verkooporders.bewerken`; it opens the list on that filter.
