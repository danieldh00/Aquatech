---
titel: Kenmerken opzoeken in het blok Specificaties
bump: minor
---

## Nieuws
- [artikelen.bewerken] De knop "Kenmerken opzoeken" staat nu in het blok "Specificaties" van een artikel. Er wordt op internet alleen gezocht naar de kenmerken van de categorie die nog leeg zijn. Onder elk veld staat een link naar de webpagina. Er wordt pas iets bewaard als je op "Opslaan" klikt.

## Changelog
- Melding: TAK-0631. `POST /api/articles/{article}/specs/lookup` vraagt nu `articles` en `attributes` en geeft voorstellen terug, net als het lezen van een PDF (`ArticleSpecReading::lookUp`, `AnthropicArticleSpecSearcher`). Er komen geen concepten meer uit het opzoeken bij één artikel; opzoeken in bulk is niet veranderd.
