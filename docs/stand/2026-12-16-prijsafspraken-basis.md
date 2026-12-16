# Prijsafspraken deel 1: tabellen en prijsregel (Melding: TAK-0043)

1. **What exists:** migration 0549 (price groups, group rules per category, custom agreements per customer, `customers.price_group_id`, `articles.no_customer_discount`), models and the pure resolver in `backend/app/Domains/PriceAgreements` (ADR 0150).
2. **What not yet:** nothing reads it. Screens (Beheer > Prijsafspraken, customer card, Nieuwe aanmeldingen), the switch-over of webshop/quotes/orders/`prijs_voor_klant` and the data conversion follow in slices 2-5.
3. **Builder choices:** own business price stays as an article exception between customer agreements and price group; "Geen klantkorting" skips a blocked discount and tries the next level; a net price above gross behaves as a surcharge.
4. **Rollout:** migration only, no visible change.
5. **Manual work for the owner:** none.
