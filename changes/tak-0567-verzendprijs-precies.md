---
titel: Verzendprijs precies zoals ingevuld
---

## Nieuws
- [webshop.inzien] Een particuliere klant betaalt de verzendprijs incl. btw precies zoals die is ingesteld. Een prijs van € 10,00 werd € 9,99 en € 14,95 werd € 14,96. Bestaande bestellingen en facturen blijven zoals ze zijn.

## Changelog
- Melding: TAK-0567. A shipping price incl. VAT keeps its own VAT from the settings to the order (`shipping_vat_cents`) instead of 21% of the rounded amount excl. VAT. Cart, checkout, order, payment, invoice, Visma, order change, dropped rest and return all use that stored amount. Business prices (excl. VAT), shipping classes and orders placed before this version do not change.
