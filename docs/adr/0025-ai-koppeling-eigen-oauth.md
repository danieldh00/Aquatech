# ADR 0025: AI-koppeling: eigen OAuth 2.1-server, geen Passport

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0017

## Besluit
- **Eigen OAuth-server** in het domein `AiConnector`, een port van de oude `oauth-server.js` en `oauth-grants.js`. Geen Laravel Passport en geen andere nieuwe dependency.
- **Dezelfde adressen als de oude app:** `/.well-known/oauth-authorization-server`, `/.well-known/oauth-protected-resource`, `/app/oauth/register|authorize|token|revoke` en de resource `/app/mcp`. Laravel bedient ze onder `/api/oauth/...`; nginx zet ze bij de cutover om.
- **Registreren zonder tabel:** het `client_id` is ondertekend met de applicatiesleutel en bevat naam en terugkeeradressen. Alleen Claude, ChatGPT of een programma op de eigen computer (localhost) kan registreren.
- **PKCE met S256 verplicht**, alleen openbare clients (`token_endpoint_auth_method: none`).
- **Tokens:** `aqt_<soort>_<tenant>.<geheim>`, alleen de SHA-256 in `oauth_grants`. Toegangstoken 1 uur, vernieuwingstoken 180 dagen met rotatie bij elk gebruik. Een tweede keer dezelfde code, of een oud vernieuwingstoken na 60 seconden, trekt de hele toestemming in.
- **Toestemming in de SPA:** `/app/oauth/authorize` controleert de aanvraag en stuurt de browser naar het scherm `/app/koppelen`, achter de gewone login met 2FA. De open aanvraag staat 10 minuten in de cache en hoort bij de eerste gebruiker die hem opent.
- **Bij elk gebruik opnieuw gecontroleerd:** account actief, uitnodiging afgerond, verplichte 2FA ingesteld, hetzelfde wachtwoord als bij de toestemming (vingerafdruk), module `ai-koppeling` aan, en een rol van het soort medewerker. Een scope werkt alleen zolang de rol het recht nog heeft.
- **Scopes** met dezelfde sleutels als de oude app; de toestemming geeft alleen scopes die de rol van de gebruiker mag. Het oude vereiste "recht Offertes" vervalt: wie geen enkele scope mag, kan niet koppelen.

## Reden
Passport brengt een eigen datamodel (clients, tokens, codes in vijf tabellen), sleutelparen en een tweede authenticatiepad mee voor wat in de oude app 800 regels was, zonder dynamische registratie met ondertekend client-id en zonder de controle per verzoek die we nodig hebben. Dezelfde adressen houden voorkomt dat gebruikers hun AI-app na de cutover anders moeten instellen.

## Gevolg
- *Vervangen door ADR 0065: bestaande toestemmingen worden wel overgenomen.* Oorspronkelijk: bij de cutover moeten gebruikers hun AI-app opnieuw koppelen: de oude client-id's zijn met een ander geheim ondertekend en de nieuwe wachtwoord-hashes geven een andere vingerafdruk. Bestaande toestemmingen worden niet geïmporteerd.
- Het MCP-eindpunt en de tools komen per domein; ze gebruiken de middleware `AuthenticateConnectorToken` (met scopes als parameter).
- Opruimen van verlopen toestemmingen: `php artisan model:prune` (het model is `MassPrunable`); inplannen gebeurt in de kernthread.
