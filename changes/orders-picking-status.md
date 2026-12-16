---
titel: Picken starten, annuleren en afronden op een bestelling
---

## Nieuws
- [orderpick] Op een bestelling in Picken staat nu "Picken starten". De bestelling krijgt dan de status In picking en kan niet meer door de klant of door medewerkers worden gewijzigd (alleen een artikel toevoegen blijft mogelijk via een bijfactuur). Met "Picken annuleren" is de bestelling weer open, met "Picken afronden" is hij Gepickt. Een vooruitbetaalde bestelling met een openstaande bijfactuur kun je niet starten.

## Changelog
Orderpick status (Melding: TAK-0042, deel 1): migration 0617 `web_orders.picking_started_at|picking_started_by|picked_at`; `POST /api/orderpick/orders/{order}/picking/{start|cancel|finish}` (recht `orderpick`), `OrderSource::setPicking|hasOpenSupplement`, lock in `OrderEditor` and shop order response; component `OrderpickPickingBar`.
