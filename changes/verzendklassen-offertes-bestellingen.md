---
titel: Verzendkosten uit de verzendklassen op offertes en handmatige bestellingen
---

## Nieuws
- [offertes] Een offerte krijgt vanzelf de regel Verzendkosten (onder Overig), berekend uit de verzendklassen van de artikelen, de klant en de postcode van het afleveradres. Pas je het bedrag zelf aan, dan blijft dat staan en zie je "aangepast"; met Opnieuw berekenen zet je het berekende bedrag terug. Kan iets alleen afgehaald worden, of gaat het naar het buitenland, dan komt er geen verzendregel. Wordt de offerte een bestelling, dan gaat de regel mee.
- [beheer] Bij een nieuwe bestelling vult Verzendkosten excl. btw zich vanzelf uit de verzendklassen, met dezelfde "aangepast" en Opnieuw berekenen. Kies je afhalen, dan vervallen de verzendkosten.

## Changelog
- Nieuw: `POST /api/quotes/shipping-class` (recht `offertes`) en `POST /api/webshop/manual-orders/shipping-class` (recht `beheer`) rekenen de verzendklasse van de regels (`CartShipping`, alleen Nederland; slaat niets op). Offerte-editor: regel met code `VERZENDKOSTEN` in Overig volgt de berekening tot er een ander bedrag staat; Nieuwe bestelling vult het veld Verzendkosten. Gedeelde weergave `ClassShippingHint.vue`. Melding: TAK-0080 (deel 3).
