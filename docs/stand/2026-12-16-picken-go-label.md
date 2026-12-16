# Picken: GO!-label op de telefoon (Melding: TAK-0042, deel 2)

- Done: card "Verzendlabel GO!" after "Picken afronden". One sales shipment + one GO! transport order per order (made on the first tap, locked per order), colli proposed from the picked pieces, registered via `GoShipments::register` (parked booking, pending mark, oversize confirmation all reused), label PDF, waybill goes as tracking code with "Order gepickt".
- Not yet: Zebra ZD420 printing (ZPL via network or Bluetooth, print method setting in Beheer), "In picking" pill on the pc order screen. The GO! label is PDF only (ZPL from GO! is unverified, TAK-0035).
- Choices: GO! applies to every non-pickup, non-own-transport order that has no DPD label; pickup orders skip the label (go.available false). Addresses, service and pickup day (next working day) are the GO! defaults; an incomplete delivery address is refused with a pointer to the pc order.
- Owner: nothing.
