---
titel: Ontvangstbon met vracht
---

## Nieuws
- [voorraad] Goederen ontvangen zonder inkooporder kan bij Inkoop > Inkooporders met Bewaren en inboeken. Die ontvangst heet nu een ontvangstbon, met een eigen markering in de lijst. Je kunt de vracht van de zending meteen invullen; die wordt over de artikelen verdeeld.
- [voorraad] Inkooporders zijn te filteren op leverancier en datum, en op alleen ontvangstbonnen. Bij een ontvangen order of bon boek je later de vrachtfactuur (ook meerdere); die vervangt het bedrag van de bon en werkt de kostprijs bij.

## Changelog
Ontvangstbon (TAK-0020, migratie 119): `purchase_orders.freight_amount` en `freight_note`; een ontvangst via `createReceived` (POST `/api/purchase-orders` met `receiveNow`) krijgt `origin` `ontvangst` en neemt `freight {amount, note}` aan, dat binnen dezelfde transactie via `freight.applyManual` over de ontvangen lagen wordt verdeeld (bron handmatig). `GET /api/purchase-orders` filtert op `origin`, `from` en `to`; de order geeft `freight` (bedrag in de kostprijs, bron, vrachtfacturen). Nieuw `POST /api/purchase-orders/:id/freight-invoices` (recht voorraad) boekt een vrachtfactuur op de ontvangen lagen van de order. Testdata met een ontvangstbon.
