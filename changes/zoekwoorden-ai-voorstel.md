---
titel: AI-voorstel voor zoekwoorden en omschrijving voor zoekmachines
---

## Nieuws
- [voorraad] In het artikelformulier (Webshop) vult de knop "Voorstel van AI" de zoekwoorden en de omschrijving voor zoekmachines (max. 160 tekens) in. Je controleert het en slaat zelf op.

## Changelog
Melding: TAK-0039. `POST /api/webshop/articles/{article}/seo-suggestion` (recht voorraad) via `SeoSuggester` (Anthropic, eigen sleutel van de organisatie, dagelijks AI-maximum), opgeschoond door `SeoSuggestion::clean`; slaat niets op. Gebruik als feature `zoekwoorden_voorstel`.
