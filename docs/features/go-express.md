# GO! Express
Registers a transport order (sales or purchase shipment) with GO! Express: waybill number and PDF label back, track link, cancel until two hours before pickup. Collo limits per service (girth, length, weight; pallets weight only) from Beheer > Koppelingen > GO! Express feed the unit check; oversize needs an explicit confirmation. GO!'s own error text is shown literally and nothing is stored.
Where: frontend/src/views/koppelingen/GoExpressView.vue, frontend/src/components/shipping/GoPanel.vue, backend/app/Domains/Purchasing/Shipments/Transport/Go/
Setting: `goExpress` (internal, password encrypted). Egress: ws.api.general-overnight.com, ws-tst.api.general-overnight.com.
Not verified against the real GO! API yet (no test account): field names in `GoClient::orderPayload`, the test host, the tracking path and the service codes. Melding: TAK-0035.
