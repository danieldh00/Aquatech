---
titel: Bedrijfsnaam ophalen bij de btw-controle
---

## Nieuws
- [klanten] Vul je bij een zakelijke klant het btw-nummer in, dan zoekt het systeem de bedrijfsnaam erbij en vult een lege naam in. Staat er al een andere naam, dan zie je de geregistreerde naam met een knop om hem over te nemen.
- In de webshop kiest een klant bij een zakelijke aanvraag (Mijn account) tussen de naam die bij het btw-nummer hoort en de eigen naam, als die verschillen.

## Changelog
- `POST /api/customers/vat-lookup` (recht `klanten`, 20 per minuut per gebruiker) geeft status, geregistreerde naam en `differs` uit de bestaande VIES-controle; `sameCompanyName` in `vies.js` vergelijkt namen zonder hoofdletters en leestekens.
- Klanten > Nieuwe klant en de klantkaart roepen dit aan bij het verlaten van het btw-veld (`wireVatLookup`).
- `POST /account/zakelijk` in de webshop vraagt VIES (10 per 10 minuten per bezoeker met btw-nummer) en toont bij een afwijkende naam de keuze `nameChoice` (`voorstel`|`eigen`); de naam komt altijd van de server, nooit uit het formulier. Het registratieformulier is niet aangepast. Het adres uit VIES wordt niet overgenomen.
