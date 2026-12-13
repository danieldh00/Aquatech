---
titel: Debiteuren naar Excel, vervaldatum aanpassen en VIES-limiet bij offertes
---

## Nieuws
- [facturen] Debiteuren kunnen naar Excel, met dezelfde zoekopdracht als op het scherm.
- [facturen] Bij een conceptfactuur kun je de vervaldatum zelf kiezen. Leeg betekent factuurdatum plus betaaltermijn.

## Changelog
`GET /api/debtors/export` (Excel, hoogstens 5000 rijen); veld `due_date` in het conceptfactuurformulier; `SaveQuoteRequest` stelt hoogstens 20 VIES-vragen per minuut per gebruiker; extra tests voor het buitenlandse offerteadres, een andere organisatie bij `invoices/articles` en bij debiteuren.
