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

## Return completion mail and the credit note number (same PR)

The completion mail (`afgerond`) was queued right after the return moved to completed, while the credit note is made
by the queued listener `CreditCompletedWebReturn` after that, so the mail always said "Je ontvangt de creditnota van
ons" instead of the old "Je creditnota <nummer> is aangemaakt ...". Now that listener sends the completion mail after
crediting (also when no credit is needed); when every try fails, `failed()` still sends it without the number.
