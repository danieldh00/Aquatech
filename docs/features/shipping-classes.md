# Verzendklassen
Shipping classes set the webshop shipping cost: a rate and a free-shipping threshold per customer type per class, pickup-only and a Wadden Islands rule; the heaviest class in a cart counts once. A class comes from the packaging, the article (or its article group, or its category chain) and an optional quantity switch per article.
Where: backend/app/Domains/Webshop/ShippingClasses/ (ShippingClasses, ClassResolver, ClassShipping, IslandPostcodes), routes /api/webshop/shipping-classes and /api/articles/{id}/shipping-class, frontend/src/components/webshop/ShippingClassesCard.vue (on Beheer > Webshop > Verzenden), frontend/src/components/articles/ArticleShippingClass.vue (card on the article screen)
ADR: 0152
