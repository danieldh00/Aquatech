# GO! Express
Registers a transport order (sales or purchase shipment) with GO! Express: waybill number and PDF label back, track link, cancel until two hours before pickup. Collo limits per service (girth, length, weight; pallets weight only) from Beheer > Koppelingen > GO! Express feed the unit check; oversize needs an explicit confirmation. GO!'s own error text is shown literally and nothing is stored.
Where: frontend/src/views/koppelingen/GoExpressView.vue, frontend/src/components/shipping/GoPanel.vue, backend/app/Domains/Purchasing/Shipments/Transport/Go/
Never twice at GO!: the order is marked `aanmelden` before GO! is called and the booking is parked encrypted on the local disk (`go-registrations/`) before it is saved; a retry finishes from the parked copy without calling GO!, and a mark without a parked copy needs "Toch opnieuw aanmelden" (`go_pending`).
Status: hourly `GoTracking::poll` (routes/console.php `transport-go-status`) maps GO!'s last status to aangemeld/opgehaald/onderweg/afgeleverd/probleem; a sales shipment gets the track link and moves to onderweg/afgeleverd (customer mail of that moment).
Setting: `goExpress` (internal, password encrypted). Egress: ws.api.general-overnight.com, ws-tst.api.general-overnight.com.
Not verified against the real GO! API yet (no test account): field names in `GoClient::orderPayload`, the test host, the tracking path, the status codes (mapped by words) and the service codes. Melding: TAK-0035.
An explicit confirmation counts for one registration; the next "Aanmelden" asks again (Melding: TAK-0395).
Registering and cancelling also change the status of the transport order; `GoPanel` emits `changed` and the card around it reads the shipment again, so the status is right without a reload (Melding: TAK-0438).
