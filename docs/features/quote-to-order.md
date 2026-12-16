# Offerte naar bestelling
An accepted quote can become a sales order (VO-number) with the quoted prices: by hand from the quote, or by itself when the customer accepts online (module verkooporder-automatisch: material lines, labour stays on the work order, one combined customer mail, notice to the company). The order links back to the quote.
Where: frontend/src/components/quotes/QuoteOrderCard.vue, backend/app/Domains/Quotes/QuoteOrderConverter.php, backend/app/Domains/Quotes/Listeners/OrderOnQuoteAccepted.php, backend/app/Domains/Webshop/Orders/QuoteOrderPlacer.php
ADR: 0129
A line with a code but no linked article gets the article of that code (old numbers count; not an article group or archived), so the order reserves and picks it (TAK-0128).
