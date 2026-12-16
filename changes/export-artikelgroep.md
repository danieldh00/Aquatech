---
titel: Artikel-export weer te importeren bij artikelgroepen
---

## Nieuws
- [voorraad] Een Excel-export van artikelen kun je weer inlezen zonder foutmeldingen op de rijen van artikelgroepen.

## Changelog
Melding: TAK-0131. `ArticleExport` laat de kolommen leeg die een artikelgroep niet heeft (`ArticleImport::NOT_FOR_GROUP`). Test in `ArticleTransferTest`.
