---
titel: Kleine fixes uit de audit
---

## Nieuws
- Het formulier "Vaak samen besteld" in de webshop werkt weer.

## Changelog
- Webshop: POST `/winkelwagen/samen` staat in `ORDER_POSTS` (FU-36).
- Meldingen: `customer_id` wordt meegelezen (FU-30).
- Facturen: `creditLineKey` rekent btw numeriek (TE-20).
- Inkoop: openstaand aantal telt nooit negatief (FU-40).
