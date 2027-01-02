# Status straight from DHL, track & trace on every purchase order, address of the customer (Melding: TAK-0649, TAK-0659, TAK-0661)

- 17TRACK is gone: client, settings, key (migration 0708 removes the setting) and allowed host. DHL eCommerce Netherlands works without a key, the other DHL services with a free key from developer.dhl.com, which nobody has asked for yet.
- New hosts for the outgoing filter: api-gw.dhlparcel.nl and api-eu.dhl.com, with aliases in `compose.yaml`, so they work after server task 050 (apps01) or 016 (VPS). Until then DHL parcels show "DHL is niet bereikbaar" and the status can be set by hand.
- DPD, BRT and the rest have no open API without a contract and their pages refuse robots: by hand.
- Cause of the empty postcode and city, most likely: a customer order made from a quote whose address was typed on one line. Such a line is now split, and an address that is not complete stops the order.
- Tested with a stand-in for DHL; the real service only after the server task.
