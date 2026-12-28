# Overzicht (dashboard)
The start page with the blocks a user's role may see: KPI's (admins choose which key figures show, in which period), open tasks, news, own plans and today's work.
Where: frontend/src/views/HomeView.vue, frontend/src/views/dashboard/KpiBlok.vue, frontend/src/views/dashboard/TakenBlok.vue, frontend/src/views/dashboard/, frontend/src/views/dashboard/KpiInstellingenView.vue
ADR: 0119
Open tasks (backend/app/Domains/Dashboard/OpenTasks.php) include "Aanbetalingsfacturen versturen": final deposit invoices that were never sent, not paid and not credited (right facturen, TAK-0129).
A task only shows to a user who can do it: planning, orders, invoices, purchasing and articles need the right to edit, not only to view (Melding: TAK-0429).
Undelivered mails (backend/app/Domains/Dashboard/FailedMails.php, Melding: TAK-0540): a mail about a quote, invoice, order, purchase order or appointment that failed is an open task with the button "Opnieuw versturen" (`POST /api/tasks/mail/{kind}/{id}`). It asks first and sends the standard text to the same address. A second click finds nothing left to send.
