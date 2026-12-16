---
titel: Artikel toevoegen aan een al verzonden bestelling
---

## Nieuws
- Medewerkers kunnen een artikel toevoegen aan een bestelling die al is verzonden. De bestelling gaat dan weer open voor een nalevering (of om af te halen). Is de bestelling al betaald of op een hele factuur gezet, dan komt er een bijfactuur voor de extra regel; bij een bestelling die per levering wordt gefactureerd volgt de factuur bij de nalevering.

## Changelog
Melding: TAK-0041. `OrderEditor::change`: staff `add` on a `verzonden` order reopens it (`nieuw`, picking columns and pre-pick slip reset) and dispatches `WebOrderSupplemented`; `WebOrderInvoicer::supplement` only counts a whole-order invoice (`web_order_shipment_id` null) as original, so shipment-invoiced orders invoice the added line with the next shipment. Order screen: `edit.open` also for `verzonden`. No migration.
