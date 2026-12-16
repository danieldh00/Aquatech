---
titel: Past bij staat nu op de productpagina's in de webshop
---

## Nieuws
- [voorraad] Een artikel dat je bij Past bij van een ander artikel zet, verschijnt in de webshop op de productpagina van dat andere artikel (bijvoorbeeld een drukschakelaar bij de pompen waar hij op past).
- Een artikel zonder voorraad blijft in het blok Past bij staan, met zijn voorraadlabel; artikelen op voorraad komen eerst.

## Changelog
Melding: TAK-0134. De catalogus-feed heeft per artikel `fitted_by` (artikelen die dit artikel in hun Past bij-lijst hebben, op naam, `RelatedForShop::fittedBy`). De shop toont ze in het blok Past bij van de productpagina (max. 8, leverbaar eerst); `relatedFor` leest de feed in plaats van de oude opslag.
