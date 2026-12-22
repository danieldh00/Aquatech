# Digitale offerte (openbare link)
Customers open a quote from a link without an account, read it, accept or decline it and sign.
Where: frontend/src/views/offertes/OpenbareOfferteView.vue, backend/app/Domains/Quotes/Http/PublicQuoteController.php, backend/app/Domains/Quotes/QuoteLink.php
ADR: 0070
The staff API only returns the address of the link (`share.url`) to a user with `offertes.versturen`; others see that a link exists, not where (TAK-0376).
