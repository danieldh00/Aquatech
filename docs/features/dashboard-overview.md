# Overzicht (dashboard)
The start page with the blocks a user's role may see: KPI's (admins choose which key figures show, in which period), open tasks, news, own plans and today's work.
Where: frontend/src/views/HomeView.vue, frontend/src/views/dashboard/KpiBlok.vue, frontend/src/views/dashboard/TakenBlok.vue, frontend/src/views/dashboard/, frontend/src/views/dashboard/KpiInstellingenView.vue
ADR: 0119
Open tasks (backend/app/Domains/Dashboard/OpenTasks.php) include "Facturen versturen": every final invoice the customer does not have yet (`Invoice::undelivered()`, right `facturen.bewerken`, TAK-0129, TAK-0540). One whose mail failed is under the undelivered mails instead.
A task only shows to a user who can do it: planning, orders, invoices, purchasing and articles need the right to edit, not only to view (Melding: TAK-0429).
Undelivered mails (backend/app/Domains/Dashboard/FailedMails.php, Melding: TAK-0540): a mail about a quote, invoice, order, purchase order or appointment that failed is an open task with the button "Opnieuw versturen" (`POST /api/tasks/mail/{kind}/{id}`). It asks first and sends the standard text to the same address. A second click finds nothing left to send.
Open tasks for quotes (Melding: TAK-0541): "Akkoord, nog niets mee gedaan" and "Klant vraagt een nieuwe offerte", the one waiting longest first, with `offertes.bewerken`; without `offertes.alle` only the own quotes.
"Verkooporders die wachten op betaling" (Melding: TAK-0544): prepaid orders entered by staff or made from a quote, oldest first, with `verkooporders.bewerken`; it opens the list on that filter.
