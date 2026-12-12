# ADR 0013: Inloggen en tweestapsverificatie in de nieuwe stack

**Status:** geldig · **Besluit van:** Daniël, 2026-12-12

## Besluit
- **Inloggen:** Sanctum met SPA-cookies en Fortify headless onder `/api/auth`.
- **Tweestapsverificatie** (TOTP met herstelcodes) blijft. Vanaf fase 1 is ze verplicht voor beheerders. Het fundament eist ze nu voor elk account.
- **Wachtwoorden:** minimaal 12 tekens, met een controle op gelekte wachtwoorden. Is die controle onbereikbaar, dan wordt het wachtwoord doorgelaten.
- **Overgang:** bestaande gebruikers krijgen een mail "wachtwoord instellen". De oude scrypt-hashes worden niet overgezet.
- **Ingelogd blijven:** standaard uit. Aan = 30 dagen, instelbaar via `AUTH_REMEMBER_MINUTES`. De termijn schuift niet op, geldt pas na wachtwoord en 2FA, en vervalt na een wachtwoordwijziging en na uitloggen.
- **Overal elders uitloggen** is beschikbaar voor elke gebruiker.
- **Verlopen sessie:** een 401 stuurt de gebruiker naar inloggen, met een veilige relatieve terugkeer naar de pagina waar hij was.
- **Auditlog:** alleen toevoegen, afgedwongen met een databasetrigger.

Niet mee: de gast per browser en de toegangscode.

## Reden
Sanctum en Fortify zijn de standaardonderdelen van het framework; eigen sessie- en wachtwoordcode vervalt. De oude hashes niet overzetten voorkomt een tweede hash-algoritme in de nieuwe code.

## Gevolg
- Bij de overgang moet de mail werken (ADR 0019) voordat gebruikers over kunnen.
- De SPA is gemak; de API dwingt 2FA en rechten zelf af.
- De bestaande regel uit de oude app (2FA verplicht voor beheerders en hoofdbeheerders) blijft daar gelden tot de cutover.
