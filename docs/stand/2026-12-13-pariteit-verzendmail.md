# Parity of the webshop shipping mail old vs new (2026-12-13)

The new stack sent its own short shipping mail ("Bestelling X is onderweg", no article codes, no backorder list, no
pickup address). Now `ShipmentText` builds it word for word as the old `web-orders-mail.js` `sendShipment` (mail types
`verzonden`, `verzonden_volgcode`, `klaar_ophalen` and the `deel_` variants). Golden test:
`scripts/omzetting/pariteit/verzendmail.mjs` runs the old mailer on 90 seeded shipments (whole order in one shipment
with prices, last shipment of an order in parts, partial shipment with backorder; DPD with/without code, pickup);
`tests/Unit/Pariteit/VerzendmailTest.php` requires the same subject and paragraphs.

Deliberate differences:
- Pallet and own delivery: the old text said "onderweg met DPD" for every carrier without a code; the new text leaves
  DPD and the promised code out for those carriers.
- Expected date on a backorder line: the earliest open purchase order per article (`IncomingDeliveries`); the old shop
  covered backorders first-ordered-first-delivered over the purchase orders, so with several waiting orders the old
  date could be later.

The dropshipping proof mail (`ShipmentProofMail`) already had the old text.
