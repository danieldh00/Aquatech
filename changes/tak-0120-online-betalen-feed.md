---
titel: Online betalen en bestellen als gast in de webshop op de nieuwe API
---

## Nieuws
- [beheer] De webshop biedt weer online betalen (iDEAL) en bestellen zonder account aan zodra Mollie is ingesteld.

## Changelog
- Melding: TAK-0120. `GET /api/shop/catalogue` geeft `payments.online` (aan in Beheer > Webshop > Betalen, Mollie-sleutel en webadres van de winkel); de Node-winkel las die sleutel al en bood zonder alleen "op rekening" en geen gastbestelling.
