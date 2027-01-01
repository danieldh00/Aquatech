# Track & trace, supplier link and delivery locations (Melding: TAK-0649, TAK-0650, TAK-0651)

- Migrations 0702 (`delivery_locations`, columns on purchase orders and suppliers) and 0703 (`purchase_order_parcels`, link of the supplier on the purchase order).
- The old columns `tracking_*` on purchase orders stay for the previous version, but nothing fills them any more; the mail with the code to the customer is gone.
- The mail with a purchase order for a customer has the link of the supplier; the text in Beheer uses `{invullink}`, and without it the link comes at the end.
- New host for the outgoing filter: the service for track & trace (replaced since, see 2027-01-01-tracking-at-dhl-every-order-tak0649.md), also on a test stand. Its alias is in `compose.yaml`, so it works after server task 048 (apps01) or 014 (VPS).
- Not built: Dutch holidays in the extra working days, an Italian page, a reminder to the supplier after some days.
- Tested with a stand-in for 17TRACK; the real service only after a key is set.
