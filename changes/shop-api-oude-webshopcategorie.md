---
titel: Webshop op de nieuwe API toont artikelen zonder categorie onder hun oude webshopcategorie
---

## Changelog
- Webshop in API-stand (`SHOP_API_URL`): een artikel zonder eigen categorie krijgt in de shop de oude webshopcategorie (`legacy_category_names` uit de catalogus van de nieuwe stack), zoals de shop zonder API al deed. Alleen weergave: de artikelcategorie blijft leeg (TAK-0005).
