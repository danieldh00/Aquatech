---
titel: Artikelen in bulk bewerken
---

## Nieuws
- [voorraad] Op Alle artikelen kun je nu filteren op leverancier en, na het aanvinken van artikelen, op *Bulk bewerken* klikken. Je kiest per veld "Geen verandering", "Wijzig naar", "Verhoog met" of "Verlaag met" (in euro of procenten) voor verkoopprijs, inkoopprijs en factor, en daarnaast voor aanbieding, afbeelding, eenheid, merk, categorie, voorraadstatus en archiveren. Eerst zie je per artikel de prijs nu en na de wijziging, met een waarschuwing voor artikelen met een afwijkende factor; pas daarna wordt er iets opgeslagen. Een inkoopprijsverhoging in procenten kan per een gekozen datum ingaan.

## Changelog
Melding: TAK-0014. Nieuw `artikelen/bulk-edit.js` (routes `GET /api/stock/supplier-links`, `POST /api/stock/bulk-edit/preview|apply`, recht `voorraad`, 60 verzoeken per 15 minuten) en frontend `artikelen/bulk-edit.js` met de knop in de bulkbalk, een leveranciersfilter en *Alles binnen filter*.
- Het voorbeeld en het doorvoeren gebruiken hetzelfde plan op de server (nooit uit de browser overgenomen); doorvoeren eist hetzelfde aantal als het voorbeeld toonde (409 bij een verschil). Hoogstens 5000 artikelen per keer; een artikel dat niet lukt blijft ongewijzigd en wordt gemeld.
- Inkoopprijs: nu = voorkeursleverancier via de prijslijstregel (`commitLine`), anders `addCostPrice`; met een ingangsdatum in de toekomst (alleen verhogen met %) komt de prijs klaar bij de voorkeursleverancier (`supplier_price_changes`) en gaat in via het uurlijkse onderhoud, waarna de verkoopprijs op factor meebeweegt. Artikelen zonder voorkeursleverancier worden dan overgeslagen met een opmerking.
- Verkoopprijs wijzigen zet de prijsbepaling op Vast; een factor wijzigen zet haar op Factor. Verkoopprijs en factor tegelijk kan niet. Aanbieding is een percentage met optionele datums (`item-promo`). Een artikelgroep en subartikelen volgen de bestaande regels (eenheid en categorie volgen de groep).
- Nieuw in `price-factor.js`: `factorsOf` (geldende factor per artikel) voor de afwijkende-factorwaarschuwing en het verhogen of verlagen van een geërfde factor. Test: `test/bulk-edit.test.js`.
