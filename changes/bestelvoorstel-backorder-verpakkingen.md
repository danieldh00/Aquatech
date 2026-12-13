---
titel: Bestelvoorstel met backorder en inkoopverpakkingen
---

## Nieuws
- In het bestelvoorstel telt een openstaande backorder van klantbestellingen mee, ook als een artikel boven zijn minimumvoorraad zit. Bij de regel staan de ordernummers.
- Heeft de voorkeursleverancier inkoopverpakkingen, dan toont het bestelvoorstel de goedkoopste combinatie, bijvoorbeeld 1 doos van 40 + 2 zakken van 10.

## Changelog
- `BackorderDemand` (Orderpick) voedt `ReorderProposal`; voorstel is minstens backorder min onderweg; `backorder` en `backorder_orders` in `GET /api/purchasing/proposal`. Melding: TAK-0023.
- `PackPlan` kiest de goedkoopste combinatie van inkoopverpakkingen (`pack_plan` in het voorstel, bedrag en aantal volgen het plan). Melding: TAK-0030.
