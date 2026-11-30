---
titel: Uitrolvenster en proefrun van migraties
---

## Nieuws
- [beheer] In Beheer > Systeem > Updates stel je een uitrolvenster in (bijvoorbeeld 's nachts): nieuwe versies worden dan alleen binnen die uren automatisch geïnstalleerd. Nu updaten werkt altijd meteen.

## Changelog
- Uitrolvenster (H-02): `policy.json` krijgt `windowEnabled|windowStart|windowEnd`; `update.sh` wacht met een automatische uitrol buiten het venster, `PUT /api/admin/system-update/window` + scherm in Beheer.
- Proefrun van migraties (H-03): `migration-dry-run.sh` laat het nieuwe image de migraties draaien op een wegwerpkopie van de nieuwste dump vóór de onderhoudsmodus; falen of te lang duren stopt de uitrol. Servertaak 023 installeert beide scripts.
- Migratiebeleid vastgelegd met een test (`migration-policy.test.js`) en `lock_timeout` van 300 s in migraties.
