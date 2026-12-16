---
titel: Bron en offertenummer bij bestellingen
---

## Nieuws
- [beheer] In Verkoop > Bestellingen staat een kolom Bron (Webshop, WhatsApp, Telefoon, E-mail, Balie, Offerte) met een filter erboven. Zoeken op een offertenummer vindt de bestelling die uit die offerte is gemaakt.

## Changelog
- Migratie 0490: `web_orders.source` (default `webshop`, bestaande bestellingen uit een offerte krijgen `offerte`). `GET /api/webshop/orders` en de Excel-export kennen `source`; zoeken (`q`) zoekt ook op het offertenummer. Melding: TAK-0040 (deel 1; handmatig bestelling invoeren, VO-nummering, automatisch aanmaken bij online akkoord en gecombineerde mail volgen).
