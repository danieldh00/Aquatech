# Zendingseenheden
Pallets, colli and envelopes with measures and weight per transport order, a proposal from the order lines, merging colli into the smallest stacking and a check per collo against the carrier's service limits.
Where: frontend/src/components/shipping/TransportUnitsPanel.vue (in both transport order cards), backend/app/Domains/Purchasing/Shipments/Transport/Units/ (API /api/purchasing/transport-orders/{id}/units)
Girth = longest side + 2 x the other two; pallets are only checked on weight. Limits come from the carrier link (`CarrierLimits`); without one nothing is checked. A merged collo keeps its parts, so merging can be undone. Uses the shipping data per article (article-shipping.md). Melding: TAK-0035.
The stacking options disappear when the selection or a measure changes (Melding: TAK-0395).
GO! gets the stored units: with unsaved rows "Aanmelden bij GO!" is off until "Zendingseenheden opslaan" (Melding: TAK-0530).
