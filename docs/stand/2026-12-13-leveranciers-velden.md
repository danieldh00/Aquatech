# Stand 2026-12-13: Leveranciersvelden

- Nieuw op de leverancier: ophaaladres, bank, BIC, crediteurnummer, valuta (standaard EUR), vooruitbetaling, aanbetaling (%), productietijd, transporttijd (dagen, 0-365), incoterm (EXW, FCA, FOB, CIF, DAP, DDP), kortingsnotitie. Migratie 0143.
- De overname-import (`importSuppliers`) leest al deze velden uit de oude database; getest in `LegacyArticleImportTest`.
- Open: kortingsuitzonderingen per artikel/categorie staan al in de prijslijstmodule; niet hier.
