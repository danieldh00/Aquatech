# Bestellingen (webshop)
Staff see, filter, cancel, ship in parts, invoice and export webshop orders; customers pay online by iDEAL and cards through Mollie or on account, and unpaid orders release stock.
Where: frontend/src/views/webshop/BestellingenView.vue, frontend/src/views/webshop/BetalenView.vue, frontend/src/views/webshop/BestellingView.vue, backend/app/Domains/Webshop/Orders/OrderPayments.php, backend/app/Domains/Webshop/Orders/
ADR: 0046
Shop session required (TAK-0203): `POST /api/shop/prices` and `POST /api/shop/orders` only price or order for a customer with that customer's shop session (`X-Shop-Session`); a `customer_id` without it is 401. A customer order (show, invoice, payment, slip, returns) opens only with the session (`OrderAccess`); guests use their guest token. The customer's own lists are `/api/shop/account/orders|backorders`; `/api/shop/customers/{id}/…` is gone.

## VAT number typed at checkout (TAK-0024, TAK-0095)
`POST /api/shop/orders` takes `vat_number`. For a logged-in private customer `VatShift::typed` checks it with VIES and the order keeps `vat_number` + `vat_check` (geldig/ongeldig/onbereikbaar); VAT stays 21% and an invalid number or VIES outage never blocks the order (Beheer can re-check). Guests are consumers: the number is ignored. Shift decisions (ADR 0092) are unchanged. The Node shop sends the typed number of a logged-in private customer (`storefront-vat-evidence.js`).
