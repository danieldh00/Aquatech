---
titel: Taak "Aanbetalingsfacturen versturen" terug op het dashboard
---

## Nieuws
- [facturen] Een aanbetalingsfactuur die niet naar de klant kon (geen mailserver, geen e-mailadres of een fout bij versturen) staat weer als taak "Aanbetalingsfacturen versturen" op het dashboard, met de reden. Klik erop om de factuur te openen en te versturen.

## Changelog
Melding: TAK-0129. `OpenTasks` telt definitieve facturen met `deposit` zonder `sent_at`, `paid_at` en `credited_at` (recht en module `facturen`), zoals `unsentDeposits` in de oude app. Test in `OpenTasksTest`.
