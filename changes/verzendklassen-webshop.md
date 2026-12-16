---
titel: Verzendklassen in de webshop
---

## Nieuws
- In de webshop rekent de bezorging in Nederland nu met de verzendklassen: de zwaarste klasse in de winkelwagen telt één keer, met de drempel voor gratis bezorgen per klanttype ("Nog € X tot gratis bezorging") en de toeslag voor de Waddeneilanden op basis van de postcode van het afleveradres. Staat er een artikel in de winkelwagen dat alleen afgehaald kan worden, of niet naar de Waddeneilanden mag, dan kan de klant alleen afhalen. Zonder verzendklassen en buiten Nederland blijven de verzendkosten zoals ze waren.

## Changelog
- Webshop (shop op de webshop-API): `priceCart` stuurt land en postcode van de aflevering mee naar `POST shop/prices` en neemt `shipping_class` over; `shippingQuote` zet de klasse over de bezorgopties (prijs, gratis-drempel, geblokkeerd). Het afrekenscherm stuurt de postcode mee bij het bijwerken van het totaal. De API rekent bij het plaatsen zelf de klassekosten en weigert met 409 `shipping_class_blocked` als de klassen bezorgen uitsluiten. Uitzondering op de bevroren `api-web-orders.js` met akkoord van de eigenaar. Melding: TAK-0080 (deel 2b).
