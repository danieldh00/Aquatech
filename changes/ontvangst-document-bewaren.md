---
titel: Document van de leverancier bewaren bij de ontvangstbon
---

## Nieuws
- Een ingelezen leveranciersdocument (pakbon of factuur) wordt bij de ontvangstbon bewaard en kan daar weer geopend worden.

## Changelog
- Nieuwe tabel `purchase_order_documents` (versleuteld, één PDF per inkooporder), routes `POST|GET /api/purchasing/orders/{order}/document`, veld `document` in het orderdetail en een veld "Document van de leverancier" op het inkoopordersscherm. Melding: TAK-0021.
