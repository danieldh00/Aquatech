---
titel: Btw-nummer opzoeken bij een nieuwe leverancier
---

## Nieuws
- [voorraad] Bij een nieuwe leverancier (of een gewijzigd btw-nummer) kun je het btw-nummer opzoeken in VIES. Een lege naam en een leeg adres worden aangevuld met wat VIES kent.

## Changelog
TAK-0073: `GET /api/suppliers/vat-lookup?vat_number=` (recht `voorraad`, eigen limiet leveranciers-vies) zoekt een btw-nummer op zonder iets op te slaan; `VatCheckResult` en de klanten-lookup geven nu ook het VIES-adres. Op een opgeslagen, ongewijzigd nummer blijft de knop het resultaat bewaren. De herhaalde VIES-controle op een webbestelling bestond al; de bulkprijswijziging valt onder TAK-0051.
