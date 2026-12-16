---
titel: Zendingseenheden op transportopdrachten
---

## Nieuws
- [voorraad] Bij elke transportopdracht (inkoopzending en verkoopzending) staat de knop Zendingseenheden: pallets, colli en enveloppen met maten en gewicht. Voorstel uit orderregels maakt een voorstel uit de verzendgegevens van de artikelen; een kleinere rol gaat daarbij in een grotere rol als die door het gat past. Selecteer twee of meer colli en kies Samenvoegen: het gewicht wordt opgeteld en de kleinste stapeling staat voorgesteld; samenvoegen kan ook weer ongedaan. Per collo staat de gordelmaat; zodra de grenzen van de vervoerder bekend zijn volgt een waarschuwing met een splitsvoorstel.

## Changelog
- Nieuw: `shipment_transport_orders.units` (jsonb, migratie 0628). Routes `GET|PUT /api/purchasing/transport-orders/{id}/units`, `POST …/units/suggest` en `POST /api/purchasing/transport-units/stack` (recht `voorraad`). Service `Transport\Units\ShipmentUnits` (opschonen, gordelmaat, stapelingen, controle per dienst), `UnitProposal` (voorstel uit verkooporderregels of openstaande inkoopregels, rollen in elkaar), poort `CarrierLimits` (nu zonder grenzen; de GO!-koppeling vult die). Paneel `TransportUnitsPanel.vue` lazy in beide transportkaarten. Melding: TAK-0035 (deel 2).
