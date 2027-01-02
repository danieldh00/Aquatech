---
titel: De website aquatechservice.nl beheren in de Hub
bump: minor
---

## Nieuws
- [website.inzien] Nieuw in het menu: Aquatechservice > Website. Je beheert daar de pagina's, diensten, projecten, stappen en reviews van aquatechservice.nl. Zodra de website is overgenomen, staat alles erin.
- [website.bewerken] De paginabouwer van de webshop werkt ook voor de pagina's van aquatechservice.nl, met de blokken van de website zelf.

## Changelog
Beheer van de inhoud van aquatechservice.nl: lijsten, formulieren, afbeeldingen en een paginabouwer, met de rechten `website.inzien`,
`website.bewerken` en `website.volledig`. De paginabouwer van de webshop staat nu in `frontend/src/page-builder/` en wordt door beide gebruikt.
`website:inlezen` weigert zodra er in de Hub iets is aangepast. De lettertypen van de website komen van de eigen server. Melding: TAK-0635.
