---
titel: Artikelen met een oud id openen weer
---

## Nieuws
- Voorraad: artikelen die uit de oude app zijn overgenomen (zoals Aquatech Pressflow 230V | 13A) laden en openen weer, en mutaties boeken werkt weer.

## Changelog
SPA: Zod `z.uuid()` is strict (RFC-versie- en variantbits) en weigerde ids die migratie 97 van de oude app als `md5(...)::uuid` maakte: de response gaf "De server gaf een onverwacht antwoord". Alle API-schema's gebruiken nu `z.guid()` (8-4-4-4-12 hex). Test in `stock.spec.ts`. Melding: voorraad laadt niet.

Mail: with MAIL_MAILER=log the Graph settings of the organisation now win (MailerSwitch, config mail.settings_win; the test stack sets MAIL_SETTINGS_WIN=0). GET /api/admin/mail gets `delivery` and Beheer > Koppelingen > Microsoft 365 warns when mail only goes to the log. Melding: mail wordt niet verstuurd.
