# Verzenden en levermethodes
Admins set carriers, shipping rates, free-shipping limits and pickup, and restrict delivery methods and delivery times per category or article.
Where: frontend/src/views/webshop/VerzendenView.vue, frontend/src/views/webshop/LevermethodesView.vue, backend/app/Domains/Webshop/ShippingSettings.php, backend/app/Domains/Webshop/DeliveryTerms.php, backend/app/Domains/Articles/DeliveryRules.php, frontend/src/components/articles/ArticleDelivery.vue (card on the article screen, API /api/articles/{id}/delivery)
ADR: 0093, 0123
See also: shipping-classes.md (shipping class per article, on the same Verzenden screen).
