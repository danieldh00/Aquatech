---
titel: Offerteregel met alleen een code reserveert voorraad
---

## Nieuws
- [offertes] Wordt een offerte een bestelling, dan krijgt een regel met alleen een artikelcode (bijvoorbeeld via de AI-koppeling) nu ook het artikel van die code. De bestelling reserveert de voorraad en de picker ziet de locatie.

## Changelog
Melding: TAK-0128. `QuoteOrderConverter` zoekt voor regels zonder `article_id` het artikel op code via `ArticleDirectory::byCodes` (oude nummers tellen mee; geen artikelgroep of gearchiveerd artikel). Test in `QuoteOrderTest`.
