---
titel: Prijsafspraken op de klantkaart
---

## Nieuws
- [beheer] Op de klantkaart van een zakelijke klant staat nu het blok Prijsafspraken: kies de prijsgroep, leg eigen afspraken vast per categorie of artikel (korting, opslag of nettoprijs, eventueel met einddatum) en controleer in de tabel welke prijs de klant per artikel krijgt en waar die vandaan komt. De prijzen gelden nog niet in de webshop en offertes; dat volgt.

## Changelog
Prijsafspraken deel 3 (Melding: TAK-0043, ADR 0150): API `GET|PUT /api/customers/{customer}/price-agreements` en `POST /api/customers/{customer}/price-check` (recht `beheer`, alleen zakelijke klanten); blok `CustomerPriceAgreementsCard` op `KlantView` met afsprakenregels en controletabel.
