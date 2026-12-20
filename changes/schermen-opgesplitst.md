---
titel: Grote schermen opgesplitst in kleinere onderdelen
---

## Changelog
Melding: TAK-0308 deel 2. Geen gedragswijziging, geen visuele wijziging.
- `FactuurView` (1256 -> 652 regels): `InvoiceCustomerCard`, `InvoiceLinesCard`, `InvoiceFinalBlock`, `InvoiceTotalsCard`, `InvoiceMailDialog`, gedeelde types in `invoice-form.ts`.
- `InkooporderView` (1167 -> 706 regels): `OrderLinesTable`, `OrderArticleAdd`, `OrderDocumentFields`, `OrderActions`, regeltypes in `order-lines.ts`.
- `ArtikelView` (1576 -> 992 regels): `ArticleBasisCard`, `ArticlePriceCard`, `ArticleShopTextCard`, formuliertypes in `article-form.ts`.
- Zoek-timers en zoekresultaten wonen nu in de onderdelen die ze gebruiken (opruimen bij unmount blijft gelijk).
