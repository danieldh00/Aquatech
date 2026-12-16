---
titel: Zoekwoorden ook inlezen via Excel
---

## Nieuws
- [voorraad] In de Excel-import van artikelen kun je de kolom Zoekwoorden invullen (gescheiden door komma's). De voorvertoning laat zien wat er verandert; een lege cel laat de zoekwoorden staan.

## Changelog
Melding: TAK-0039. `Zoekwoorden` is nu een gewoon importveld (`ArticleImport::fields()`), geschoond via `KeywordLists::clean` (max. 500 tekens), geschreven naar `shop_article_terms.keywords`; de export zet de kolom bij de veldkolommen.
