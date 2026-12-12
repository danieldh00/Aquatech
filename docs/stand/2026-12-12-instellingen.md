# Stand 2026-12-12: Instellingen, modules, kleuren en documentopmaak (golf 1)

## Wat er staat
- **Domein `Settings`** (`backend/app/Domains/Settings/`), migratie 0050:
  - Tabel `settings` (per organisatie één rij per sleutel, waarde als jsonb, uniek op `tenant_id` + `key`).
  - Service `Settings` (`get`, `bool`, `int`, `string`, `array`, `set`, `forget`, `view`) met alle sleutels en standaarden in één register (`SettingsRegistry`). Een ander domein voegt een instelling toe met één regel daar.
  - Geheimen (nu `anthropicApiKey`) versleuteld met Laravel Crypt; naar de frontend gaat alleen `set` en `…` + de laatste 4 tekens.
  - `GET|PUT /api/admin/settings` (recht `beheer`, limiet, FormRequest per type, audit `settings.updated` met alleen de sleutels).
- **Modules aan/uit**: register `ModuleRegistry` (modules en onderdelen uit `modules.js`/`module-switches.js`, zonder Hoofdbeheer, testomgevingen en Uitbesteden), opgeslagen als instelling `modules`.
  - `Modules::isOn(string $key): bool` houdt rekening met `partOf` en `needs`; een onbekende sleutel is een programmeerfout.
  - Middleware `module:<sleutel>`: een schrijfverzoek op een uitgezette module geeft 409 `{ code: 'module_off' }`; lezen blijft werken.
  - `GET|PUT /api/admin/modules` (alles of niets, audit `modules.updated`); `modules` staat in `/api/me` voor elke ingelogde gebruiker.
  - De SPA verbergt menuregels met `module` als die module uit staat (`visibleNavigation`, `moduleOn` in `session.ts`).
- **Kleuren**: instelling `theme` (hoofdkleur, knoppen, accent; contrast met witte tekst minstens 4,5 voor de eerste twee), `GET|PUT /api/admin/theme`. Openbaar `GET /api/theme.css` overschrijft de `:root`-variabelen van `huisstijl.css` (ETag, `no-cache`; leeg bij de standaardkleuren), gekoppeld in `index.html` na `huisstijl.css`.
- **Documentopmaak**: instelling `documentLayout` (logo als PNG-data-adres ≤ 300 kB en ≤ 2400 px, op inhoud gecontroleerd; positie, hoogte, kop balk|wit, kopkleur met contrast ≥ 4,5, accent, lettertype, bedrijfsgegevens, voettekst, paginanummers), `GET|PUT /api/admin/document-layout`.
- **Schermen** Beheer > Instellingen, Modules, Kleuren en Documentopmaak (`/app/beheer/...`), lui geladen; paden in `spa-routes.conf` en de rooktest; routes en tabel `settings` op `omgezet` in de omzetlijst.

## Wat nog niet
- Geen voorbeeld-PDF bij Documentopmaak (`POST /api/admin/document-layout/preview`): de PDF-motor komt in golf 3.
- Geen `POST /api/admin/settings/test-ai` (AI-sleutel testen): volgt met het AI-domein.
- De afgeleide kleuren van de oude `theme.js` (`derive`) zijn niet overgenomen: `huisstijl.css` heeft geen afgeleide variabelen.
- Het logo wordt alleen op PNG-kop en afmetingen gecontroleerd (geen GD in de image); de PDF-motor moet een onleesbare PNG netjes weigeren.
- Er zijn nog geen routes die `module:<sleutel>` gebruiken; elk omgezet domein zet het op zijn schrijfroutes.
- Import van de bestaande instellingen uit de oude database.
- Backendtests zijn lokaal niet gedraaid (geen PHP 8.5/vendor in de sandbox): alleen `php -l`; ze draaien in CI.
- Geen mockup met drie opties: de schermen volgen de opbouw van Gebruikers, Rollen en Nieuws.

## Keuzes van de bouwer
- Modules die in de oude app een bestaande instelling bedienden (`FEATURES` met `setting`, zoals `werkorder-automatisch`, `aanbetaling-automatisch`) zijn hier gewone vlaggen in `modules`; het domein dat die functie omzet leest `Modules::isOn`.
- De kleuren komen als stylesheet (`/api/theme.css`) omdat de CSP geen inline stijl toestaat; openbaar, omdat ook het inlogscherm de kleuren gebruikt.
- `/api/theme.css` mag zonder bevestigde tweestaps (zoals `/api/me`), anders ziet een beheerder zonder 2FA de standaardkleuren.

## Handwerk voor de eigenaar
- Geen. De migratie draait bij de uitrol mee.
