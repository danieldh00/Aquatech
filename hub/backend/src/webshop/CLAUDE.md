# Webshop (backend/src/webshop)

Only the rules for this folder; on conflict the root `CLAUDE.md` wins. The full memory is in the root `CLAUDE.md` (search by term, do not read everything).

- Webshop = `/`, app = `/app/`. Links in mails and SEO always via `publicBaseUrl` (`shopPayment.publicUrl`), never from the Host header. The shop is not live yet: keep it non-indexable; a new public page that belongs in search results gets a `canonicalPath`.
- Prices: a business price always via `priceBusiness`/`priceCart`, never `business_price`/`sale_price` directly. Wholesale = highest of tier, customer and category discount (not summed); consumers never get category discount. Order lines to stock via `stockQtyOf`.
- A new route on an order goes via `orderAccessOf`, not `orders.getForUser` alone. A guest is always a consumer and always pays online.
- Delivery/pickup: test on `method !== 'ophalen'`, never on `'dpd'`. A packing slip via `pdfFor`, never `packingSlipsPdf` directly. What is still to be delivered via `remainingOf`/`withFulfilment`.
- A new public form: captcha action in `ACTIONS`, `captchaGate` after the limit and before the work, `captchaFields`, and a limit via `createRateLimiter`.
- Orderpick routes (`/api/orderpick`): `requireRight('orderpick')`, never return prices or addresses.
- A new setting that drives an external system: `liveOnly: true`. A warm shop page costs 0 queries (`queries.test.js`).
- Tests: `test/helpers/webshop-world.js`, fakes `mollie-fake.js`, `vies-fake.js`, `pdok-fake.js`, `captcha-fake.js`.
