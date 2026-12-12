# 0047 Mailinstellingen in de app en overname uit de oude app

Datum: 2026-12-12 · Status: aangenomen · Vult aan: ADR 0019, ADR 0013

## Context
ADR 0019 zet de gegevens van Microsoft Graph alleen in de omgeving van de server (`GRAPH_*`, `MAIL_FROM_ADDRESS`). De oude app bewaart ze in de database: `mailServer` (tenant, client, afzender) en het versleutelde geheim `mailGraphSecret`. Bij de overstap krijgen alle gebruikers een mail "wachtwoord instellen" (ADR 0013). Zonder werkende mail kan dan niemand inloggen. De eigenaar vroeg of de nieuwe app de mailinstellingen van de oude overneemt: dat deed hij niet.

## Besluit
- **Instellingen in de app.** Vier instellingen in Beheer > Instellingen, sectie *E-mail (Microsoft Graph)*: `mailGraphTenantId` (GUID of domeinnaam), `mailGraphClientId` (GUID), `mailSender` (postvak) en het geheim `mailGraphSecret` (versleuteld met de app-sleutel, nooit terug naar het scherm). Daarvoor komt het instellingstype `text` bij (korte tekst met een vast patroon).
- **Rangorde.** Zijn alle vier ingevuld, dan gaat de mail daarmee; anders gelden de waarden uit de omgeving (ADR 0019 blijft als terugval). `MailAccount` leest dit bij elke verzending, zodat een wijziging zonder herstart van de queue-worker werkt. Het token in het geheugen hoort bij één set gegevens; een ander geheim haalt een nieuw token.
- **Overname uit de oude app.** `php artisan mail:import-oud [--dry-run] [--sleutelbestand=<pad>] [--organisatie=<slug>]` leest `mailServer` en `mailGraphSecret` uit het oude schema (`LegacySchema`). Het geheim wordt ontsleuteld met de hoofdsleutel van de oude app (zelfde formaat als `vault.js`: HKDF-SHA256 met info `aquatech:velden`, AES-256-GCM, AAD `<tenant>:mailGraphSecret`) en opnieuw versleuteld met de sleutel van deze app. Het geheim wordt nooit getoond. Zonder sleutelbestand komen alleen tenant, client en afzender mee. Gebruikt de oude app SMTP, dan wordt niets opgeslagen (de nieuwe app kent alleen Graph).
- **Testmail.** Knop *Testmail sturen* in Beheer > Instellingen (`POST /api/admin/mail/test`, recht `beheer`, 5 per 10 minuten): alleen naar het eigen adres van de beheerder, via de queue. `GET /api/admin/mail` zegt waar de gegevens vandaan komen (`settings`, `environment`, `none`), nooit de waarden.
- **Noodroute.** `php artisan gebruikers:wachtwoordlink <e-mail>` toont een eenmalige link "wachtwoord instellen" zonder mail (zelfde geldigheid als een uitnodiging, een eerdere link vervalt, audit `auth.password_link_shown`). Alleen op de server, bedoeld als servertaak bij een storing van de mail.

## Reden
De mail is een voorwaarde voor de overstap. Overnemen uit de oude database voorkomt dat de eigenaar geheimen opnieuw moet opzoeken en in een omgevingsbestand moet zetten. Instellingen in de app passen bij de rest (Mollie, AI-sleutel) en zijn zonder servertoegang te herstellen.

## Gevolg
- Volgorde bij de overstap (zie `docs/omzetting/cutover.md`): mail overnemen → testmail → pas daarna uitnodigingen versturen.
- De hoofdsleutel van de oude app is alleen tijdens de overname nodig, als bestand op de server.
