# 0057 Retouren van webshopbestellingen in de nieuwe stack

Datum: 2026-12-12. Status: aangenomen.

## Context
Oude bron: `hub/backend/src/webshop/web-returns.js` (retour als JSON in `web_returns.data`). De nieuwe stack heeft bestellingen (ADR 0046) en zendingen per tabel (ADR 0055).

## Besluit
- Tabellen `web_returns` (nummer `<bestelnummer>-R<n>`, status, reden, notities, wie/wanneer besloten en afgerond) en `web_return_lines` (verwijzing naar de bestelregel, gevraagd en goedgekeurd aantal). Migratie 0480. Naam, code, eenheid en prijs komen altijd van de bestelregel, nooit uit het verzoek.
- Aanvragen via de shop (`/api/shop/orders/{order}/returns`, shopsleutel, eigen klant of gasttoken, anders 404): binnen 14 dagen na de **laatste zending**, alleen verzonden stuks. Een deellevering kan dus al retour voordat de rest is geleverd.
- Wat terug kan = verzonden min alles wat in een retour staat behalve ingetrokken (gevraagd aantal: een afgewezen deel kan niet opnieuw).
- Statussen zoals de oude app: aangevraagd → goedgekeurd, afgewezen of ingetrokken; goedgekeurd → afgerond. Afwijzen en deels goedkeuren vragen een toelichting voor de klant. Beheer onder `/api/webshop/returns` (recht `beheer`, zoals bestellingen).
- Afronden boekt (optioneel) terug op voorraad via de poort `ReturnStock` (uitvoering `Stock\StockReturnStock`: soort `retour`, bron `retour:<nummer>`, tegen de huidige kostprijs). In dezelfde stap kan een terugbetaling worden aangevraagd (ADR 0058).
- Crediteren hoort bij het domein Facturen: na de commit volgt het event `WebReturnCompleted(returnId, orderId)`. De webshop maakt zelf geen creditnota.
- Voorstel terugbetaling: goedgekeurde stuks tegen de regelprijs incl. btw, plus verzendkosten als een particulier de hele bestelling terugstuurt, nooit meer dan de betaling nog heeft.

## Nog niet
- Mail aan de klant bij goedkeuren, afwijzen en afronden; SPA-scherm Retouren; retourlabel DPD; terugboeken tegen de FIFO-kostprijs van de afboeking (nu: huidige kostprijs).
- Oude retouren komen mee met de import van oude bestellingen.
