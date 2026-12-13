# Order delivery time (ETA) kept with the order, old vs new (2026-12-13)

Gap from the parity work (see `2026-12-13-pariteit-bestelmail.md`): the old shop kept the indicative delivery time it
showed at checkout on the order (`data.shipping.eta`) and used it in the confirmation (`{levertijd}`), the company notice
("Aan de klant doorgegeven: ...") and the order page. The new API did not keep it, so all three missed it.

Now:
- `web_orders.eta` (migration 0528, additive) holds `{text, min, max, day_type}`; min/max null = "op aanvraag".
- The shop still computes the lead time itself from the catalogue feed (ADR 0093) and sends the snapshot of the chosen
  option with `POST /api/shop/orders`; the API validates the shape and stores it. It is indicative text, not money, so
  the API does not recompute it.
- `OrderConfirmationText::etaSentence` ports `DeliveryTimes.etaSentence`; the golden file `bestelmail.json` now covers
  "ca. 1-2 dagen", "ca. 3-5 werkdagen", "direct", "op aanvraag", no snapshot and pickup.
- `webshop:import-oud` maps `data.shipping.eta`.

Not done: quote orders (offerte → bestelling) carry no ETA, as in the old app. The Vue order detail in Beheer does not
show it (the old Beheer did not either).
