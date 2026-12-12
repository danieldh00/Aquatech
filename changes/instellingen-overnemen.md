---
titel: Alle instellingen uit de oude app gaan mee naar de nieuwe versie
---

## Nieuws
- [beheer] Bij de overstap neemt de nieuwe versie vanzelf alle instellingen uit de oude app over: AI-sleutel, Mollie, DPD, bedrijfsgegevens, facturatie, documentopmaak, kleuren, webadressen en welke modules aan staan. Ook eigen rollen en de accounts van medewerkers komen mee; zij stellen bij het eerste inloggen een nieuw wachtwoord in. Wie tweestapsverificatie had, houdt dezelfde authenticator-app en krijgt nieuwe herstelcodes. Persoonlijke voorkeuren, zoals de startpagina, gaan ook mee.

## Changelog
Nieuwe stack (ADR 0085): `instellingen:import-oud --auto` als stap `instellingen` in de eerste-start-keten (na mail). `LegacySettingsMap` geeft elke oude sleutel een status (overgenomen, elders, geparkeerd, niet); `LegacySettingsMapTest` en `scripts/omzetting/instellingen.mjs` laten CI falen bij een ongemapte sleutel. Alle oude waarden staan in het archief `legacySettings` (geheimen opnieuw versleuteld), te lezen met `ParkedSettings`. `LegacyTeamImport` neemt eigen en aangepaste rollen en personeelsaccounts over (uitgenodigd, zonder mail, zonder oude hash; bevestigde 2FA-geheimen gaan mee in de Fortify-kolommen met nieuwe herstelcodes). Bestaande instellingen worden nooit overschreven. Migratie 0022: `users.preferences` (jsonb) voor de persoonlijke voorkeuren uit de oude app.
