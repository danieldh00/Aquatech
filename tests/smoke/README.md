# Rooktests na een uitrol

Playwright-tests tegen de live omgeving, alleen lezen. De workflow `.github/workflows/rooktests.yml` start na elke
geslaagde *Release*, wacht tot de server de nieuwe versie draait (`wait-for-version.js`, tot 30 min, een nieuwere live versie telt ook; de server rolt
binnen ~15 min uit) en voert dan `rooktests.spec.js` uit. Bij een fout faalt de run en komt er een GitHub-issue
(label `rooktest`), of een opmerking bij het open issue.

Secrets staan in de GitHub-omgeving `rooktest` (Settings > Environments > rooktest > Environment secrets; *Deployment branches* = alleen `master`, zodat een andere branch ze niet kan lezen), alle optioneel; zonder gebruikersnaam en wachtwoord worden de ingelogde tests overgeslagen:

| Secret | Inhoud |
|---|---|
| `SMOKE_USERNAME` | Testaccount met een eigen rol zonder rechten of met alleen `nieuws` (nooit `beheer`; de test laadt alleen het dashboard), met tweestapsverificatie (de app vraagt die van elk account, zie `SMOKE_TOTP_SECRET`) en zonder verplichte wachtwoordwijziging |
| `SMOKE_PASSWORD` | Wachtwoord van dat account |
| `SMOKE_TOTP_SECRET` | Setup-sleutel (tekst, base32) van de authenticator van dat account; de test berekent er de 6-cijferige code mee (RFC 6238) |

Optionele repository-variabele `SMOKE_BASE_URL` (standaard `https://aquatech.den-hollander.com`).
Handmatig starten: Actions > Rooktests > Run workflow (optioneel zonder te wachten op een versie).
Lokaal: `cd tests/smoke && npm ci && npx playwright install chromium && SMOKE_BASE_URL=… npx playwright test`.
