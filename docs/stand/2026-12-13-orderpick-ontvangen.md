# Stand 2026-12-13: orderpick Ontvangen

## Wat er staat
- Tabs Picken / Ontvangen (Tellen volgt) boven de orderpick-schermen (`OrderpickModes`).
- Lijst `/orderpick/ontvangen`: besteld en deels ontvangen orders, eerst de vroegste verwachte datum; scanveld (scanner of camera) voor ordernummer, referentie of artikel.
- Order `/orderpick/ontvangen/:id`: huidige regel met locatie, aantal vooraf ingevuld, − / +, OK, Niet geleverd, "Bevestig zonder scan"; meer dan besteld toont een waarschuwing en vraagt `allow_over`; voortgang blijft een dag op het toestel; boeken via `POST /api/orderpick/receipts/{order}/receive`.
- ADR 0141.

## Wat nog niet
- Tellen-scherm, offline picken (volgende PR's).
