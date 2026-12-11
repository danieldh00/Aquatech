---
titel: Bestelling bij de leverancier vanuit een klantorder
---

## Nieuws
- [voorraad] Bij een artikel staat nu het vinkje "Laten leveren door leverancier" (blok Leveranciers). Een klantorder met zo'n artikel zet automatisch een concept-bestelling klaar bij de voorkeursleverancier, één per leverancier. Er wordt niets verstuurd zonder jouw goedkeuring.
- [beheer] In de geopende bestelling staat het blok "Bestelling bij leverancier": het concept aanpassen (aantallen, regels weghalen, opmerking), het afleveradres kiezen (adres van de klant, ons magazijn of een ander adres zoals een doorstuurpartij) en "Goedkeuren en versturen". De leverancier krijgt een e-mail met PDF, wij een kopie. Met de knop "Bestelling naar leverancier" maak je het concept aan als het er nog niet is. Het tabblad Backorders toont alle bestellingen bij leveranciers met status Concept, Verstuurd of Track & trace ontvangen.
- [beheer] De volgcode van de leverancier sla je op bij de leveranciersbestelling. Gaat de levering naar de klant, dan krijgt de klant daarna automatisch een e-mail met de track & trace. Het veld bij de eigen verzending heet nu algemeen "Volgcode".

## Changelog
- Migratie 121: `stock_items.supplier_delivers`; `purchase_orders.web_order_id`, `delivery_kind`, `delivery_to`, `tracking_code`, `tracking_at`, `tracking_mailed_at` (unieke index per klantorder en leverancier, herkomst `klantorder`).
- `artikelen/supplier-fulfilment.js` (concept per leverancier uit een klantorder, aangeroepen via de nieuwe haak `webOrders.onPlaced`, ook na een offerte-bestelling), `artikelen/delivery-address.js` (afleveradres klant, magazijn of anders).
- Routes `GET /api/purchase-orders/customer-orders`, `POST …/customer-orders/generate`, `POST /api/purchase-orders/:id/approve-send` (bestellen en mailen in één stap, kopie via bcc) en `POST …/:id/tracking` (mail naar de klant via `sendSupplierTracking`); `PUT /api/purchase-orders/:id` neemt `delivery` aan; `PUT /api/stock/items/:id/supplier-delivers`.
- De PDF toont het afleveradres en ons klantnummer bij de leverancier; zonder leveranciersnummer staat de interne artikelcode in de kolom. Bestellingen die niet naar ons magazijn gaan tellen niet mee als voorraad onderweg.
