# Verzendgegevens per artikel
Shape, measures and weight per unit of an article (base unit and each packaging), as the basis for proposing and checking shipment units.
Where: frontend/src/components/articles/ArticleShipping.vue, backend/app/Domains/Articles/ShippingSpecs.php (API /api/articles/{id}/shipping)
A box, bag or piece has length x width x height; a roll has outer diameter, inner diameter and height. Stored in mm and grams in `articles.shipping_specs`; the base weight stays `articles.weight_grams`. A sub-article without own data follows its article group; a packaging without data gets factor x the base weight. Melding: TAK-0035.
