# DPD verzendlabels
Orderpick prints a DPD label per shipment and stores the tracking code.
Where: frontend/src/views/koppelingen/DpdView.vue, backend/app/Domains/Orderpick/Dpd/, backend/app/Domains/Orderpick/ShippingLabels.php
ADR: 0056
Lost answer (TAK-0530): after a timeout, a 5xx or a parcel number without a label, DPD may already have a paid parcel. The label route then answers 409 `label_pending` with the reference to look up in the DPD portal, and asks DPD again only with `confirm_pending: true`. A clear refusal or no connection at all can be retried freely.
