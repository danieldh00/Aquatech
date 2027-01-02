# Track & trace van leveranciers
Staff or the supplier enter the link of the carrier at any ordered purchase order; the status comes from DHL itself or is set by hand. For a customer order the customer sees only the steps and the expected day in the block "Levering" on the order page.
Where: backend/app/Domains/Purchasing/Parcels/, backend/app/Domains/Webshop/Orders/OrderDeliveries.php, frontend/src/components/purchasing/SupplierParcels.vue, frontend/src/shop/components/order/OrderDeliveries.vue, Beheer > Koppelingen > Track & trace
Melding: TAK-0649, TAK-0650, TAK-0659

- `TrackingLink` reads number and carrier from the address; the server never opens the link. A short link from a mail of DHL (`/lnk/CID…`) holds no number: the number is asked. `Carriers` says per carrier which API follows it; '' = by hand.
- `FollowParcelsJob` runs every hour and sends only the number. `DhlEcommerceClient` (Netherlands) needs no key. `DhlUnifiedClient` (Express and other countries) needs the free key of developer.dhl.com and stays under 250 questions a day. All others, DPD and BRT included, have no open API: staff set the status by hand, which always wins.
- A number DHL does not know after 24 hours, and every parcel we cannot follow, is an open task for staff.
- Conditions of DHL Unified: the line in `credit` stands next to its data for the customer, and number and link are wiped 30 days after delivery (`ParcelTracking::forget`).
- The list of purchase orders shows the parcel that is furthest behind and the day the last one arrives (`ParcelSummary`). "Aangekomen" never books stock: that is the receipt.
- `CustomerDeliveries` is the only way to the customer: no number, link, country, supplier or location in a page, answer, mail or PDF, and no carrier besides that one line of DHL. A parcel with a problem shows "Levertijd volgt".
- The supplier's own page (`/app/track`, English, no account): random token in the fragment, stored as a hash, 90 days, staff can renew or withdraw it. It shows only the order number and our name, can only add, asks for the number when the link has none, and answers the same for every link that does not work.
