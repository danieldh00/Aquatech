# Zakelijke kortingen
Admins set discount percentages for business customers per product category.
Where: frontend/src/views/webshop/ZakelijkeKortingenView.vue, backend/app/Domains/Webshop/CategoryDiscounts.php
ADR: 0122
A signed-in business customer is always priced with its Prijsafspraken (price group and custom agreements), in the cart and, since TAK-0332, on every shop page too (`CustomerShopPrices`, `ShopPricer::customerCatalogue`, cached 30 s per customer). These category discounts and the customer card's fixed wholesale discount therefore no longer change any price a signed-in customer sees or pays; they only feed the generic catalogue business price.
