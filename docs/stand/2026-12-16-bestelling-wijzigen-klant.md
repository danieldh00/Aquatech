# Bestelling wijzigen: klant wijzigt zelf (TAK-0041, deel 3)

## Wat er staat
- Webshop-API `POST /api/shop/account/orders/{order}/changes` (shop-sessie, eigen bestelling, 30 per minuut): toevoegen, aantal wijzigen, regel verwijderen via `OrderEditor` met actor `klant`. De klant kan nooit een prijs meegeven.
- Alleen als de bestelling open is en `customer_edit_allowed` aan staat. Na picken of bij een betaalde bestelling alleen toevoegen; een hoger aantal op een betaalde bestelling wordt een toegevoegde regel met het verschil (dus een bijfactuur).
- Na een wijziging: nieuwe orderbevestiging naar de klant en een melding "Klant wijzigde bestelling" naar het bedrijfsadres. De wijziging staat in het bestellogboek met de klant als actor.
- `GET /api/shop/orders/{id}` geeft `order.edit` {allowed, paid, full}.
- Node-shop: blok "Bestelling wijzigen" op `bestelling/<id>/` met formulier, vaste meldingen en bij niet-toegestaan de tekst "Neem contact met ons op om je bestelling te wijzigen".

## Wat nog niet
- Toevoegen na verzending of facturering en blokkade picken bij open bijfactuur (TAK-0042).
- Bestelscherm met alle facturen en openstaand bedrag.

## Keuzes van de bouwer
- Een hoger aantal op een betaalde bestelling wordt als nieuwe regel tegen de prijs van vandaag berekend (niet de prijs van de oorspronkelijke regel). Het gewenste totaal per artikelcode telt de oorspronkelijke en al toegevoegde regels mee, binnen de lock in `OrderEditor`; hetzelfde verzoek twee keer voegt dus niets toe en stuurt geen tweede mail.
- `api-web-orders.js` (adapter van de shop-storefront) is aangepast zoals eerder in TAK-0063/0087; valt onder de uitzondering voor de storefront.
- Gasten wijzigen niet (account vereist).

## Handwerk voor de eigenaar
Geen.
