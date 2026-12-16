---
titel: Prijsafspraken voorbereid
---

## Changelog
Prijsafspraken deel 1 (Melding: TAK-0043, ADR 0150): tabellen `price_groups`, `price_group_rules`, `customer_price_agreements`, kolommen `customers.price_group_id` en `articles.no_customer_discount` (migratie 0549), en de prijsregel `PriceAgreements\CustomerPriceRules` (klant+artikel > klant+categorie > zakelijke prijs > prijsgroep+categorie > normaal; opslag zonder actie of staffel). Nog nergens in gebruik.
