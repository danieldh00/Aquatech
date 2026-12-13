---
titel: Nieuwe app: leveranciersvelden uit de oude app
---

## Nieuws
- Bij een leverancier kun je weer bank, BIC, crediteurnummer, valuta, ophaaladres, vooruitbetaling, aanbetaling, productie- en transporttijd, incoterm en een notitie over de korting vastleggen.
- Bij de overstap uit de oude app komen de bestaande waarden van deze velden mee.

## Changelog
- Migratie 0143: elf kolommen op `suppliers`; `SupplierRequest` controleert ze.
- `LegacyArticleImporter::importSuppliers` neemt de elf velden over uit de oude database.
- Formulier in `LeveranciersView` uitgebreid.
