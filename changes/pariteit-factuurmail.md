---
titel: Factuurmail gelijk aan de oude app
---

## Nieuws
- [facturen] Een factuur voor een Engelstalige klant krijgt weer een Engelse mail, met datum en bedrag in Engelse schrijfwijze.
- [facturen] Bij een creditfactuur staat in de mail weer "Het bedrag verrekenen wij met u.", bij een al betaalde factuur "Deze factuur is al voldaan, dank u wel."

## Changelog
- `InvoiceSender::values`/`draft`: zelfde invulwaarden als oud `invoice-mail.js` `valuesOf`: Engels onderwerp en Engelse tekst voor een Engels document (de ingestelde teksten zijn Nederlands), `{soort_klein}` zonder "de", `{betaling}` voor credit en betaald, `{klant}` valt terug op "klant", `{datum}`/`{vervaldatum}` als 5-3-2026 (nl) of 05/03/2026 (en), `{bedrag}` in de notatie van de documenttaal met vaste spatie.
- `InvoicePdf::money`/`date`: notatie per documenttaal; een Engelse PDF toont bedragen weer als €1,234.50.
- Test: `tests/Feature/Pariteit/FactuurmailTest.php` met 120 gouden gevallen uit de oude app (`scripts/omzetting/pariteit/factuurmail.mjs`).
