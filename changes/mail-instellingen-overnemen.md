---
titel: Mailinstellingen in de nieuwe app en overnemen uit de oude
---

## Nieuws
- [beheer] In de nieuwe app staan de gegevens van de mail (Microsoft Graph) bij Instellingen, met een knop om een testmail naar jezelf te sturen.

## Changelog
Nieuwe stack (ADR 0047): instellingen `mailGraphTenantId`, `mailGraphClientId`, `mailSender` en geheim `mailGraphSecret` (nieuw instellingstype `text`); de Graph-mailer gebruikt ze vóór de omgeving (`MailAccount`). `GET /api/admin/mail` en `POST /api/admin/mail/test` (recht `beheer`, alleen naar het eigen adres). Artisan `mail:import-oud` (neemt de Graph-gegevens en het versleutelde geheim over uit de oude database, met `--dry-run`) en `gebruikers:wachtwoordlink` (link "wachtwoord instellen" zonder mail). Cutover-checklist in `docs/omzetting/cutover.md`. Geen migratie, geen nieuwe dependencies.
