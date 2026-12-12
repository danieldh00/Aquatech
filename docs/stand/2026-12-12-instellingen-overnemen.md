# Stand 2026-12-12: alle instellingen uit de oude app overnemen

## Gedaan
- Inventaris van alle 76 sleutels in `hub/backend/src/platform/settings.js` (`FIELDS`), elk met status in `LegacySettingsMap` (ADR 0085).
- `instellingen:import-oud` (stap `instellingen` in `Takeover::STEPS` en `entrypoint.sh`, direct na mail): overname van de sleutels met status `overgenomen`, archief `legacySettings` van alles, rollen en medewerkers via `LegacyTeamImport`.
- CI-bewaking: `LegacySettingsMapTest` (PHP) en `scripts/omzetting/instellingen.mjs` in `inventaris.mjs --check`.
- Vergelijking als Excel in de projectbestanden (`laravel-vue-omzetting/instellingen-overname-vergelijking.xlsx`).

## Volgt
- Geparkeerde sleutels (verzending, SEO, captcha, back-up naar Drive, bewaking, offerte- en mailsjablonen, etiketten, zakelijke kortingen, levermethodes, KPI's, prijsfactoren, vracht): het domein dat ze omzet leest ze met `ParkedSettings` en zet de status in de kaart op `overgenomen` (de test dwingt dat af zodra de sleutel in `SettingsRegistry` staat).
- Schermen die de voorkeuren gebruiken (startpagina, kopie van mails, seizoensherinneringen) lezen `users.preferences` zodra hun domein om is.
