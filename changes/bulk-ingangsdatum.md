---
titel: Bulk prijzen met ingangsdatum en alles binnen het filter kiezen
---

## Nieuws
- [voorraad] Bij Prijzen wijzigen kun je een ingangsdatum voor de inkoopprijs kiezen; de nieuwe prijs wordt dan ingepland en gaat op die dag in.
- [voorraad] In de artikellijst kies je met één klik alle artikelen binnen het filter (maximaal 500 per keer), niet alleen de pagina.

## Changelog
TAK-0092: `article_cost_changes` (migratie 0615) + uurlijkse ronde, `cost_effective_on` op de bulk-prijzen, `GET /api/articles/ids` met gedeelde `ArticleListFilter`.
