# Bestellingen (webshop)
Staff see, filter, cancel, ship in parts, invoice and export webshop orders; customers pay online by iDEAL and cards through Mollie or on account, and unpaid orders release stock.
Where: frontend/src/views/webshop/BestellingenView.vue, frontend/src/views/webshop/BetalenView.vue, frontend/src/views/webshop/BestellingView.vue, backend/app/Domains/Webshop/Orders/OrderPayments.php, backend/app/Domains/Webshop/Orders/
ADR: 0046

## VAT number typed at checkout (TAK-0024, TAK-0095)
`POST /api/shop/orders` takes `vat_number`. For a logged-in private customer `VatShift::typed` checks it with VIES and the order keeps `vat_number` + `vat_check` (geldig/ongeldig/onbereikbaar); VAT stays 21% and an invalid number or VIES outage never blocks the order (Beheer can re-check). Guests are consumers: the number is ignored. Shift decisions (ADR 0092) are unchanged. The Node shop sends the typed number of a logged-in private customer (`storefront-vat-evidence.js`).
