---
titel: Bestaande artikelen omzetten naar sprekende codes
---

## Nieuws
- [voorraad] Artikelen > Omzetten: bestaande artikelen krijgen een sprekende code (merk.soort.diameter.draadmaat). Soort, diameter en draadmaat worden uit de omschrijving gelezen; u controleert en zet om. De oude code blijft als oud nummer vindbaar.

## Changelog
Artikelen: GET en POST /api/articles/code-conversion (recht voorraad; hoogstens 1000 per keer, 10 per minuut). Voorstel uit de naam (`CodeReading`), omzetten in één transactie per aanvraag met nieuwe controle per regel; oude code wordt een oud nummer (`article_aliases`), audit `articles.codes_converted`.
