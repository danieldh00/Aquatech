# Stand 2026-12-12: AI-koppeling, inloggen voor de koppeling (golf 1)

## Wat er staat
- **Domein `AiConnector`** (`backend/app/Domains/AiConnector/`), een eigen OAuth 2.1-server (ADR 0024):
  - Tabel `oauth_grants` (migratie 0090): per toestemming gebruiker, app, terugkeeradres, scopes, vingerafdruk van het wachtwoord en alleen de SHA-256 van code, toegangs- en vernieuwingstoken, met `last_used_at`.
  - `GET /api/oauth/authorization-server` en `GET /api/oauth/protected-resource`: metadata (RFC 8414 en 9728), met de openbare adressen van de oude app.
  - `POST /api/oauth/register`: dynamische registratie met ondertekend `client_id` (30 per uur per bezoeker).
  - `GET /api/oauth/authorize`: controleert app, terugkeeradres, PKCE (S256), resource en scopes en stuurt door naar `/app/koppelen` (60 per minuut).
  - `POST /api/oauth/token` (autorisatiecode en vernieuwen met rotatie) en `POST /api/oauth/revoke` (120 per kwartier).
  - `GET|POST /api/ai-connector/requests/{aanvraag}`: het toestemmingsscherm; alleen scopes die de rol mag. Audit `ai_connector.allowed` en `ai_connector.denied`.
  - `GET /api/ai-connector/connections` (eigen koppelingen, met `all=1` en recht `beheer` die van iedereen) en `DELETE /api/ai-connector/connections/{id}` (audit `ai_connector.revoked`).
  - Middleware `AuthenticateConnectorToken` voor het latere MCP-eindpunt: Bearer-token naar gebruiker, bij elk verzoek opnieuw gecontroleerd (account actief, uitnodiging afgerond, 2FA waar verplicht, zelfde wachtwoord, module aan, geen klant), optioneel met scopes als parameter. Nu alleen gebruikt in de tests.
  - Scopes-register `Scopes` met de sleutels en teksten van de oude app en per scope de benodigde rechten.
- **Schermen** `/app/koppelen` (toestemming: Toestaan of Weigeren) en `/app/ai-koppeling` (gekoppelde apps, het adres om te koppelen, intrekken; met `beheer` ook die van anderen), met een menuregel in de groep Account (`module: 'ai-koppeling'`).
- Beide paden staan in `spa-routes.conf` en de rooktest; de OAuth-routes van de oude app en de tabel `oauth_grants` staan op `omgezet` in de omzetlijst.

## Nginx bij de cutover
De AI-apps kennen de adressen van de oude app. Bij de cutover gaan deze paden naar Laravel (met herschrijven):

| Openbaar pad | Laravel |
|---|---|
| `/.well-known/oauth-authorization-server` en `/.well-known/oauth-authorization-server/app` | `/api/oauth/authorization-server` |
| `/.well-known/oauth-protected-resource` en `/.well-known/oauth-protected-resource/app/mcp` | `/api/oauth/protected-resource` |
| `/app/oauth/register`, `/app/oauth/authorize`, `/app/oauth/token`, `/app/oauth/revoke` | `/api/oauth/register|authorize|token|revoke` |
| `/app/mcp` | het MCP-eindpunt, zodra dat in Laravel staat |

Tot dan bedient de oude app deze paden; de nieuwe routes zijn er alleen onder `/api/oauth/...`.

## Wat nog niet
- Het MCP-eindpunt en de tools: die komen per domein (ADR 0017).
- De moduleschakelaar zelf (`App\Domains\Settings\Modules`) bouwt het domein Instellingen; deze PR gebruikt hem alleen. Het menu filtert nog niet op `module`.
- Opruimen van verlopen toestemmingen inplannen (`model:prune`, het model is `MassPrunable`): hoort in de kernthread.
- Import van bestaande koppelingen: bewust niet, gebruikers koppelen na de cutover opnieuw (ADR 0024).
- De meldingen van de server bij 403 (koppeling uit, geen rechten) komen niet in de SPA, omdat de API-client alleen de status bewaart; het scherm geeft per status een eigen uitleg.
- Een mockup met drie opties is niet gemaakt; de schermen volgen de opbouw van Nieuws en Gebruikers.

## Keuzes van de bouwer
- Geen Passport, eigen implementatie (ADR 0024).
- Het toestemmingsscherm is een SPA-scherm in plaats van een server-gerenderde pagina: `authorize` zet de aanvraag 10 minuten in de cache en stuurt door. De eerste ingelogde gebruiker die hem opent is de eigenaar ervan.
- Koppelen kan als de rol minstens één scope mag (in de oude app: recht Offertes verplicht).
- Uitzetten van de module trekt geen toestemmingen in: tokens werken pas weer als hij weer aan staat. Een uitgeschakeld account, nieuw wachtwoord of klantrol trekt de toestemming wel in bij de volgende vernieuwing.
- Intrekken van een eigen koppeling kan ook als de module uit staat.

## Handwerk voor de eigenaar
- Geen. De migratie draait bij de uitrol mee. De nginx-regels hierboven horen bij de cutover.
