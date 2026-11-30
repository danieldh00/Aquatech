---
titel: Fouten van de bezoeker tellen niet meer als serverfout
---

## Nieuws
- Een verzoek met een onleesbaar adres, onbekende compressie of afgebroken upload geeft een nette melding in plaats van een foutcode, en telt niet meer mee in de bewaking van serverfouten.
- Een terugbetaling die Mollie meteen als mislukt teruggeeft blijft als "terugbetalen nodig" staan.

## Changelog
- Audit 1.47.8 TE-08: de laatste foutafhandelaar geeft 4xx-fouten met `expose` (body-parser, router) als `bad_request` terug zonder foutteller.
- Audit 1.47.8 TE-15 (vervolg): een terugbetaling die Mollie direct als `failed` of `canceled` teruggeeft wordt niet vastgelegd en zet `refundNeeded`.
