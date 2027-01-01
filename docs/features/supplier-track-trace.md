# Track & trace van leveranciers
Staff paste the link of the carrier at a purchase order for a customer order; the customer sees only the steps and the expected day in the block "Levering" on the order page.
Where: backend/app/Domains/Purchasing/Parcels/, backend/app/Domains/Webshop/Orders/OrderDeliveries.php, frontend/src/components/purchasing/SupplierParcels.vue, frontend/src/shop/components/order/OrderDeliveries.vue, Beheer > Koppelingen > Track & trace
Melding: TAK-0649, TAK-0650

- `TrackingLink` reads number and carrier from the address; the server never opens the link. `FollowParcelsJob` asks 17TRACK every hour and sends only the number and the carrier. Without a key staff set the status by hand; a status or date set by hand always wins.
- Only dates of the carrier itself count, no predictions of 17TRACK. GLS Netherlands and PostNL need a postcode there, which we do not send: set those by hand.
- `CustomerDeliveries` is the only way to the customer: no carrier, number, link, country, supplier or location in a page, answer, mail or PDF. A parcel with a problem shows "Levertijd volgt" and becomes an open task for staff.
- The supplier's own page (`/app/track`, English, no account): random token in the fragment, stored as a hash, 90 days, staff can renew or withdraw it. It shows only the order number and our name, can only add, and answers the same for every link that does not work.
