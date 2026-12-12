# 0055 Orderpick, zendingen en afboeken in de nieuwe stack

Datum: 2026-12-12. Status: aangenomen.

## Besluit
- Nieuw domein `App\Domains\Orderpick`. Het leest bestellingen alleen via de poort `OrderSource` (uitvoering `Webshop\Orders\FulfilmentOrders`) en boekt voorraad alleen via `ShipmentStock` (uitvoering `Stock\StockShipmentStock`). Zo blijven de webshop- en voorraadbestanden verder ongemoeid.
- Een zending is een eigen rij: `web_order_shipments` (nummer per bestelling, wie, wanneer, vervoerder, volgcode, label) en `web_order_shipment_lines` (regel, aantal). Migratie 0520. Het oude `data.shipments` in JSON vervalt; wat geleverd is volgt uit de som per regel.
- Te picken = status `nieuw` en op rekening of betaald. De lijst (`GET /api/orderpick/orders`, max 200) en het detail geven nooit prijzen, adres of klantnaam (recht `orderpick`, module `orderpick`).
- Picken (`POST /api/orderpick/orders/{id}/pick`) is één zending in één transactie: bestelling op slot, `shipment_count` moet gelijk zijn aan wat het scherm kende (anders 409 `changed`), aantallen per regel hoogstens het restant. De voorraad wordt afgeboekt met `StockLedger::book` (soort `afboeking`, bron `webshop:<nummer>`), de reservering krimpt tot het restant. Is alles geleverd, dan gaat de bestelling naar `verzonden` en volgt het event `OrderShipped` na de commit.
- Een deellevering mag altijd; het oude vinkje *Deellevering toestaan* komt niet terug (de picker kiest per regel).
- Pakbon per zending als PDF met de eigen schrijver (ADR 0031): de tweede en volgende zending heten *Nalevering bij bestelling*, met kolommen Besteld/Eerder/Nu/Volgt.
- Het scherm Orderpick (`/app/orderpick`) werkt op 375 px: scannen met een toetsenbordscanner (Enter) of de camera via `BarcodeDetector` waar de browser die heeft, per regel OK of *Niet aanwezig*.

## Waarom
- Poorten houden de modulegrenzen hard en laten de webshop-thread parallel werken.
- Een tabel per zending maakt pakbon, label en volgcode per zending eenvoudig en controleerbaar, zonder JSON-tellingen.
- `shipment_count` voorkomt dubbel picken vanaf twee schermen.

## Nog niet
- Leverbaar volgt nu uit de voorraadstand (geen eerst-besteld-eerst-geleverd over open bestellingen, geen verwachte datum uit inkoop).
- Geen offline picken en geen bewaarde voortgang per gebruiker.
- Backorder-redenen met voorraadcorrectie, verzendmail, retour en terugbetalen: vervolg-PR.
- Goederenontvangst en tellen in de orderpick-app (golf 4).
