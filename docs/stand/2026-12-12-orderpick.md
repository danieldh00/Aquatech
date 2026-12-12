# Stand 2026-12-12: orderpick, zendingen en DPD-labels (golf 3)

## Wat er staat
- **Domein Orderpick** (`backend/app/Domains/Orderpick/`): te picken bestellingen, detail op magazijnlocatie met scancodes, picken als zending, pakbon per zending, DPD-label per zending. Routes onder `/api/orderpick` (recht en module `orderpick`).
- **Zendingen**: tabellen `web_order_shipments` en `web_order_shipment_lines` (migratie 0520). Afboeken via `Stock\StockShipmentStock`, reservering krimpt mee; volledig geleverd = status `verzonden` + event `OrderShipped`.
- **DPD**: koppeling in Beheer > Koppelingen > DPD verzendlabels, verbinding testen, label één keer maken en versleuteld bewaren.
- **SPA**: schermen Orderpick (`/app/orderpick`, menu Magazijn), Orderpick-bestelling (scannen, camera, per regel aantal) en DPD verzendlabels.
- **Bevroren in hub/**: orderpick- en DPD-bestanden (`docs/omzetting/bevroren.json`, domein `orderpick-verzenden`).
- **Besluiten:** ADR 0055, ADR 0056.

## Wat nog niet
- Retour en terugbetalen via Mollie, uurtaak voor verlopen onbetaalde bestellingen, verzendmail op `OrderShipped`.
- Backorder-redenen met voorraadcorrectie, eerst-besteld-eerst-geleverd en verwachte datums.
- Offline picken, goederenontvangst en tellen in de app (golf 4).

## Keuzes van de bouwer
Alle in ADR 0055 en 0056.

## Handwerk voor de eigenaar
- Na de overstap: DPD-gegevens invullen in Beheer > Koppelingen > DPD verzendlabels, verbinding testen, testmodus uit.
