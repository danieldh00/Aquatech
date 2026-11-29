---
titel: Webshop bepaalt de artikellijst staat standaard uit
---

## Nieuws
- De webshopkoppeling archiveert of herstelt geen artikelen meer tenzij je "Webshop bepaalt de artikellijst" zelf aanzet; artikelen die je in de Hub maakt blijven altijd staan. [voorraad]

## Changelog
- `mirror` in `shopSource` is nu standaard uit (`=== true`) in `sanitizeShop`, `shop-sync.js`, `server.js` en Beheer. `mirrorShop` archiveert alleen artikelen die aan een webshopproduct hingen (`shop_product_id`) (FU-15).
