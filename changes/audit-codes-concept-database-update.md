---
titel: Artikelcodes en concept afgedwongen, updates ook zonder draaiende app
---

## Nieuws

- Een artikel met een gekozen soort krijgt alleen nog een code die met merk en soort begint; een afwijkende code wordt geweigerd met een duidelijke melding. [voorraad]
- Artikelen uit een Excel-import komen als concept binnen en zijn dus niet meteen zichtbaar in de webshop. [voorraad]
- Bewaking waarschuwt als de vertrouwde proxy op de server niet is ingesteld. [beheer]
- Servertaak 022: een update rolt ook uit als de huidige versie niet meer start (de back-up vooraf gebruikt dan een eenmalige container). [beheer]

## Changelog

- `create` en `update` van artikelen controleren met `codeFitsGroups` dat de code begint met MERK.SOORT (of SOORT zonder merk) van de gekozen soort, gevolgd door niets, een punt of een streepje; anders 409 op `code` (audit 1.47.8, FU-21).
- `applyItemImport` zet nieuwe artikelen op `shopSync: false` (concept) tenzij de invoer anders zegt (FU-20).
- Migratie 108: `created_at` van `main_groups`, `sub_groups`, `item_aliases` en `item_documents` is `timestamptz` (DB-04); alle nog niet gevalideerde foreign keys en controles worden gevalideerd, een constraint waarop bestaande rijen niet voldoen blijft NOT VALID met een melding (DB-06).
- `update.sh` maakt de back-up vooraf met `docker compose run --rm` (database wordt meegestart) als de back-up in de draaiende app mislukt (TE-13, servertaak 022 installeert het script opnieuw).
- Nieuwe bewakingscontrole `proxy`: waarschuwing als `TRUSTED_PROXIES` ontbreekt op een server met updatescript (BV-15).
