# GO! Express (Melding: TAK-0035, deel 3)

- Done: link in Beheer > Koppelingen (setting `goExpress`, encrypted password, carrier choice, pickup window, our address, limits per service in mm/grams), `GoLimits` behind `CarrierLimits`, register/label/cancel per transport order (`GoShipments`, lock against double registration, oversize 409 `go_oversize` until confirmed, cancel until 2 h before pickup in Europe/Amsterdam), migration 0632 (`carrier_*` columns), egress hosts, `GoPanel.vue` inside the units panel.
- Unverified (no GO! test account or public docs): request field names, test host, tracking path, public track URL, service codes. All in `GoClient`/`GoSettings::SERVICES` so a correction is one place.
- Follows (deel 4): hourly status poll (`GoClient::status`), status into sales shipment mails, TAK-0042 label step.
