---
titel: Specificaties ophalen uit PDF of foto
bump: minor
---

## Nieuws
- [artikelen.bewerken] In het blok "Specificaties" van een artikel staat de knop "Informatie ophalen uit PDF of foto". De lege velden worden ingevuld met wat er in de PDF's en op de foto staat, in de juiste eenheid en per variant. Je ziet waar elke waarde vandaan komt en wat je moet controleren. Er wordt pas iets bewaard als je op "Opslaan" klikt.
- [artikelen.inzien] De tabel "Specificaties" in de webshop toont alleen nog de kenmerken van de categorie, in de volgorde van de categorie. Een artikel zonder ingevulde kenmerken houdt zijn oude lijst.

## Changelog
- Melding: TAK-0631. `POST /api/articles/{article}/documents/specs` leest alleen de gevraagde kenmerken van de categorie uit PDF's en foto's en geeft voorstellen terug (`SpecProposals`, `SpecUnit`); er wordt niets opgeslagen en er komen geen concepten meer uit een PDF.
- De knop "Specificaties uit PDF lezen" bij de PDF's is weg.
- `SpecShopFeed`: vrije specificaties en de afmetingen staan niet meer onder ingevulde kenmerken.
