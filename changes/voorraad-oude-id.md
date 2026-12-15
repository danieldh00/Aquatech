---
titel: Artikelen met een oud id openen weer
---

## Nieuws
- Voorraad: artikelen die uit de oude app zijn overgenomen (zoals Aquatech Pressflow 230V | 13A) laden en openen weer, en mutaties boeken werkt weer.

## Changelog
SPA: Zod `z.uuid()` is strict (RFC-versie- en variantbits) en weigerde ids die migratie 97 van de oude app als `md5(...)::uuid` maakte: de response gaf "De server gaf een onverwacht antwoord". Alle API-schema's gebruiken nu `z.guid()` (8-4-4-4-12 hex). Test in `stock.spec.ts`. Melding: voorraad laadt niet.
