---
titel: Winkelwagen zegt waarom een bestelling niet lukt
---

## Nieuws
- [webshop.inzien] Lukt een bestelling in de webshop niet omdat er te weinig voorraad is, dan noemt de winkelwagen het artikel.
- [inkoop.inzien] De knop "GO! gebeld, geannuleerd" vraagt eerst om een bevestiging.

## Changelog
- Checkout refused for stock goes back to `/winkelwagen/?tekort=<codes>`; the cart names those articles (TAK-0420).
- Confirmation before a transport order that GO! no longer cancels is closed by hand (TAK-0388).
- The day a ship was last seen on the shipment page is the day in Amsterdam (TAK-0388).
- The article page says "De subartikelen zijn bijgewerkt." after every change of the list, also after Losmaken (TAK-0391); the count import names its real limit of 5000 rows (TAK-0389).
