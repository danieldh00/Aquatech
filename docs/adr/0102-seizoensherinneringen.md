# ADR 0102: Seizoensherinneringen

Datum: 2026-12-12 · Status: aangenomen

## Context
De oude app mailt klanten met een installatie in het voorjaar (beregening opstarten) en najaar (winterklaar maken) en toont de herinnering in het portaal met een knop om onderhoud aan te vragen (`uitvoering/season-reminders.js`, tabel `season_reminders_sent`, instelling `seasonReminders`). Een klant zet de mails uit via een voorkeur.

## Besluit
- **Instelling `seasonReminders`** (`items`: sleutel, titel, maand, dag, tekst; hoogstens 6, zonder geldige de twee standaarden), te wijzigen via `GET|PUT /api/admin/season-reminders` (recht `beheer`). Aan/uit is de module `seizoensherinneringen` (onderdeel van `portaal`, standaard uit; de stand komt mee met ADR 0085).
- **Tabel `season_reminders_sent`** (migratie 0392): per klantkaart, sleutel en jaar één rij (uniek), `skipped` als de klant de mails uit heeft of geen geldig adres. Een rij wordt eerst geclaimd (`insertOrIgnore`) en dan via de queue gemaild; een mislukte mail geeft de claim vrij.
- **Ronde elk uur** (`routes/console.php`): alleen met module en mailaccount, tot 21 dagen na de datum, hoogstens 100 mails per ronde. Ontvangers: klantkaart met een account dat niet uit staat, niet geanonimiseerd, en minstens één werkorder die niet geannuleerd of verwijderd is.
- **Portaal**: `GET /api/portal/season` geeft de herinneringen tot 60 dagen na de datum en of het account de mails krijgt; `PUT` met `subscribed` zet de voorkeur `seasonReminders` van het account. De knop in mail en portaal opent `/portaal/meldingen/nieuw?herinnering=<sleutel>` en vult een onderhoudsmelding in.
- **Overname** in de stap `meldingen`: de herinneringen uit het archief van de oude instellingen (alleen als er nog niets is opgeslagen) en welke klant welke herinnering al kreeg (oude `user_id` = id van de klantkaart).

## Gevolgen
- Zolang de oude app draait moet de module daar uit staan, anders krijgt een klant twee mails.
