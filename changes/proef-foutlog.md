---
titel: Oorzaak van een mislukte proefverversing zichtbaar
---

## Nieuws
- [beheer] Mislukt het verversen van de proefomgeving, dan toont Beheer > Systeem > Updates de oorzaak en de laatste logregels. Wachtwoorden en sleutels staan daar niet in.

## Changelog
- Servertaak 0002 bewaart bij een mislukte start de containerstanden en de laatste 60 logregels per dienst in `laatste-fout.log`; 0003 zet die (zonder wachtwoorden, tokens en sleutels) als `update/status/proef-fout.log` neer en zet de eerste foutregel in de statusmelding.
- `platform/proefomgeving.js`: `log` in `GET /api/admin/proefomgeving` (alleen bij `mislukt`, laatste 80 regels, gewone bestanden, zonder stuurtekens); uitklapblok in de proefkaart.
- Nieuwe stack: `web` bereikt PHP-FPM via de eigen alias `hub-php` op het interne netwerk `web`, niet via de dienstnaam `app`. `web` zit ook in het gedeelde netwerk van de tunnel, waar `app` naar een andere container wees; daardoor mislukte de eerste proefstart (`connect() failed (111)`). Test `ops/servertaken/tests/compose-namen.test.sh` bewaakt dit.
