---
titel: Tweestapsverificatie verplicht voor beheerders
---

## Nieuws
- [beheer] Beheerders en hoofdbeheerders moeten voortaan tweestapsverificatie gebruiken. Wie dat nog niet heeft, komt na het inloggen op Mijn profiel en kan pas verder als het aan staat. Andere rollen merken er niets van.

## Changelog
- Aanvalsanalyse 1.50.4, AV-01: middleware in `server.js` na de wachtwoordpoort. Een eigen account met rol `beheerder` of `platform_admin` zonder `totp_enabled_at` krijgt op de API 403 `totp_setup_required` (behalve `me`, `health`, `config`, `auth/*`, `account/password|profile|totp*`); pagina's sturen relatief door naar `profiel/?tweestaps=verplicht`. Ook een AI-koppeling (`userForGrant`) van zo'n account werkt niet. `totp_enabled_at` staat in de sessiekolommen (`USER_COLUMNS`), dus geen extra query.
- Noodschakelaar `ADMIN_TOTP_REQUIRED=0` (omgeving). De testhulp zet hem standaard uit; `test/admin-totp-required.test.js` test de regel. De wegwerp-app van de hersteltest gebruikt de schakelaar (servertaak `020-hersteltest-tweestaps` installeert de bijgewerkte scripts).
- Test `klant-routes.test.js`: een klant komt via geen enkele route met een id bij een offerte, werkorder of plan van een ander (IDOR).
