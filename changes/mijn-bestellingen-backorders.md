---
titel: Backorders in Mijn bestellingen
---

## Nieuws
- In de webshop zie je onder Mijn bestellingen welke artikelen nog in backorder staan, met de verwachte leverdatum of "Levertijd volgt". Op de pagina van een bestelling staat per regel wat al geleverd is, wat nog komt en de zendingen met volgcode.

## Changelog
Webshop (Melding: TAK-0087): `api-web-orders.js` neemt het blok `fulfilment` van de bestelling en `backordersForUser` (`shop/customers/{id}/backorders`) over; `storefront-order-pages.js` toont het blok Openstaande backorders in de bestelhistorie en het blok Levering op de bestelpagina. Een fout bij het ophalen van de backorders laat de historie gewoon laden. Factuur- en pakbondownloads per bestelling volgen later.
