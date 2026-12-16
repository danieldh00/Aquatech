---
titel: Btw-nummer bij afrekenen vastleggen op de bestelling
---

## Nieuws
- [webshop] Een btw-nummer dat een ingelogde particuliere klant bij het afrekenen invult, wordt door de API bij VIES gecontroleerd en met de uitslag op de bestelling bewaard. De btw blijft 21%.

## Changelog
TAK-0095: `POST /api/shop/orders` accepteert `vat_number`; `VatShift::typed` controleert het bij VIES (ongeldig formaat = ongeldig zonder VIES-vraag, storing = onbereikbaar) en `OrderPlacer` bewaart nummer + `vat_check` op de bestelling. Gasten blijven particulier: hun `vat_number` wordt genegeerd. De Node-shop stuurt het veld nog niet mee (aparte stap).
