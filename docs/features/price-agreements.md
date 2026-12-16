# Prijsafspraken
Price groups for business customers with a discount or surcharge per product category (sub-categories inherit), managed in Beheer > Prijsafspraken. The customer card of a business customer has a Prijsafspraken block: price group, own agreements per category or article (korting, opslag, nettoprijs, optional end date) and a check table that shows the resulting price, its source and the margin per article code.
Where: frontend/src/views/PrijsafsprakenView.vue, frontend/src/views/klanten/prijsafspraken/, backend/app/Domains/PriceAgreements/PriceGroups.php, backend/app/Domains/PriceAgreements/CustomerAgreements.php, backend/app/Domains/PriceAgreements/CustomerPriceCheck.php, backend/app/Domains/PriceAgreements/CustomerPriceRules.php
ADR: 0150
