---
titel: Alle instellingen uit de oude app gaan mee naar de nieuwe versie
---

## Nieuws
- [beheer] Bij de overstap neemt de nieuwe versie vanzelf alle instellingen uit de oude app over: AI-sleutel, Mollie, DPD, bedrijfsgegevens, facturatie, documentopmaak, kleuren, webadressen en welke modules aan staan. Ook eigen rollen en alle accounts komen mee, van medewerkers en van webshopklanten. Iedereen logt in zoals voorheen: met dezelfde gebruikersnaam of hetzelfde e-mailadres, hetzelfde wachtwoord en dezelfde authenticator-app. Alleen de herstelcodes zijn nieuw. Persoonlijke voorkeuren, zoals de startpagina, gaan ook mee.

## Changelog
Nieuwe stack (ADR 0085): `instellingen:import-oud --auto` als stap `instellingen` in de eerste-start-keten (na mail). `LegacySettingsMap` geeft elke oude sleutel een status (overgenomen, elders, geparkeerd, niet); `LegacySettingsMapTest` en `scripts/omzetting/instellingen.mjs` laten CI falen bij een ongemapte sleutel. Alle oude waarden staan in het archief `legacySettings` (geheimen opnieuw versleuteld), te lezen met `ParkedSettings`. `LegacyTeamImport` neemt eigen en aangepaste rollen en alle accounts met wachtwoord over (medewerkers en klantaccounts) met id, gebruikersnaam, oude scrypt-hash en bevestigde 2FA (Fortify-kolommen, nieuwe herstelcodes). `LegacyAwareHashManager` controleert de oude hash met dezelfde Node-crypto en `PasswordRehash` vervangt hem bij de eerste inlog (app en shop). Inloggen kan ook met de gebruikersnaam; `/login` in de SPA stuurt door naar `/inloggen`. Bestaande instellingen worden nooit overschreven. Migratie 0022: `users.username` en `users.preferences` (jsonb).
