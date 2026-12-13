---
titel: Nieuwe app: vracht op de inkooporder
---

## Nieuws
- Een ontvangen inkooporder toont nu welke vracht in de kostprijs zit en laat een vrachtfactuur boeken, zoals in de oude app. De order heeft ook weer "Excel voor de leverancier".

## Changelog
- Inkooporder-detail: blok "Vracht in de kostprijs" (`OrderFreightPanel`) op `GET /api/purchasing/orders/{id}` (veld `freight`) en `POST …/freight-invoices`.
- `GET /api/purchasing/orders/{id}/excel` (OrderExcelController) en knop in `SupplierOrderPanel`.
