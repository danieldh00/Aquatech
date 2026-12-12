---
titel: Tijdelijke prijsaanpassing per artikel
---

## Nieuws
- [voorraad] Bij een artikel kun je nu een tijdelijke prijsaanpassing (actie of verhoging, in procenten of een bedrag) met een start- en einddatum instellen. De vaste verkoopprijs blijft ongewijzigd en de aanpassing gaat vanzelf in en uit.
- Bij een verlaging ziet een particuliere klant in de webshop de oude prijs doorgestreept met de aanduiding "Aanbieding" en het voordeel in procenten en euro's. Een verhoging toont alleen de nieuwe prijs. Zakelijke klanten houden hun korting over de gewone prijs en betalen nooit meer dan de actieprijs.

## Changelog
- Melding: TAK-0013. Migratie: `stock_items.promo_kind|promo_value|promo_from|promo_until` (aanpassing met teken, bedrag excl. btw, datums Europe/Amsterdam inclusief).
- `artikelen/item-promo.js`: opschonen, stand (actief/gepland/verlopen), `applyTo` en `capBusiness` (vangnet: zakelijk nooit meer dan de particuliere actieprijs; een verhoging raakt zakelijk niet).
- Catalogus (`buildCatalog`) en `priceCart`: particulier volgt de aanpassing, zakelijke prijs en categoriekorting rekenen over de brutoprijs. Een verpakking met een eigen prijs doet niet mee; een verpakking zonder prijs volgt de stukprijs. Subartikelen hebben een eigen aanpassing (geen erfenis van de artikelgroep).
- Artikelformulier: blok *Tijdelijke prijsaanpassing* (ook bij een nieuw artikel); de artikellijst toont "Actie actief/gepland".
