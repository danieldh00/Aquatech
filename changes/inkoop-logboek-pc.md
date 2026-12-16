---
titel: Logboek van inkooporders en leveranciers op de pc
---

## Nieuws
- [voorraad] Een inkooporder toont nu ook op de pc de datums, status, foto's en het logboek dat in de mobiele app is vastgelegd.
- [voorraad] Bij een leverancier staat het logboek: gesprekken en wijzigingen van al zijn inkooporders, met een link naar de order.

## Changelog
- Nieuw: `GET /api/purchasing/suppliers/{supplier}/logbook` (recht voorraad): logboekregels van alle orders van de leverancier en gesprekken op de leverancier zelf, nieuwste eerst, max. 200, met `order_id` en `order_number` (Melding: TAK-0036).
- `GET /api/purchasing/orders/{order}/timeline` vraagt nu alleen recht voorraad (lezen); statusknoppen en datums blijven `pwa.inkoop`.
- Frontend: `OrderTimelineCard.vue` op het inkooporderscherm, `SupplierLogbook.vue` in het leveranciersvenster, gedeelde `PurchaseLogbookList.vue`; `src/pwa/api/timeline.ts` verhuisd naar `src/api/order-timeline.ts`.
