# 0133 Mijn profiel en startpagina

Status: aangenomen (2026-12-13)

## Besluit
Mijn profiel (`/profiel`, voetregel van het menu) vervangt de losse pagina Beveiliging en combineert, zoals in de oude app, persoonlijke gegevens, voorkeuren, wachtwoord en tweestapsverificatie. `/beveiliging` blijft bestaan als plek waar een gebruiker zonder bevestigde 2FA heen wordt gestuurd.

- `GET|PUT /api/account/profile`: alleen het eigen account (nooit een id uit het verzoek). Velden: naam, e-mail, telefoon, `start_page`, `mail_copy`. Een ander e-mailadres vraagt het huidige wachtwoord en is daarna niet meer bevestigd. Andere sleutels in `users.preferences` (nieuwsmarkering) blijven ongemoeid.
- `/api/me` geeft `start_page`; de eerste keer dat het overzicht in een tabblad opent gaat de router één keer naar die pagina (`sessionStorage`).
- Dashboard: de blokken *Verder werken* (laatste concept van de planner in deze browser, alleen van dezelfde gebruiker) en *Mijn plannen* (zes eigen plannen) staan weer onder de taken.

## Bewust niet
Het hoofdbeheer-menu (organisaties) blijft weg zolang multitenancy uit staat.
