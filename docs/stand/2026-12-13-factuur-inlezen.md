# Latere factuur inlezen op een ontvangen order (TAK-0021, rest)

- Gedaan: `POST /api/purchasing/orders/{order}/invoice/read` (vergelijken, niets wijzigen) en `…/invoice/apply` (prijzen naar orderregel, resterende voorraadlagen en artikel bij nieuwste ontvangst). Gedeelde `SupplierDocumentReading`, matcher met vaste leverancier, `CostLayers::reviseUnitCost`. Kaart *Factuur inlezen* op de inkooporder. ADR 0130.
- Open: factuurbestand bij de bon bewaren (loopt mee met het bewaren van documenten), vrachtfactuur-PDF inlezen, prijs per verpakking (TAK-0030).
