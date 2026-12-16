---
titel: Zoekwoorden per artikel
---

## Nieuws
- [voorraad] Bij Webshop-gegevens van een artikel staat nu een veld Zoekwoorden. Zet er synoniemen en spelfouten in (bijvoorbeeld "presflo, drukschakelaar"); de zoekbalk van de webshop vindt het artikel er dan mee. Klanten zien de woorden nergens.

## Changelog
- Migratie 0607: `shop_article_terms.keywords` (nullable, 500 tekens). Veld in `ArticleShopTerms.vue`, opslag via de terms-route, en `CatalogueFeed` voegt de zoekwoorden van artikel en artikelgroep toe aan `aliases`, zodat de bestaande zoekfunctie ze meeneemt. Melding: TAK-0039 (deel 1; AI-concept, migratie van bestaande meta-omschrijvingen en Excel volgen).
