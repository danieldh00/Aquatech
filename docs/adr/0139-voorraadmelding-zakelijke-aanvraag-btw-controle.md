# 0139: Back-in-stock notice, answering a business request, VAT check per order

Status: accepted (2026-12-13)

## Context
Three functions of the old shop were still missing in the new stack: the "notify me when back in stock" mail, approving or rejecting a business-account request (with the notice to the company), and checking the VAT number of an order again.

## Decision
- **Back-in-stock notice.** Table `shop_stock_alerts` (migration 0525: tenant, article, email, unique per article and address). `POST /api/shop/stock-alerts` (shop key) refuses unknown articles (404), articles that are in stock (409) and more than 10 open notices per address (429). Round `webshop-voorraadmelding` every 15 minutes queues one mail per notice for articles with free stock (`StockAvailability`) and deletes the notice afterwards. Notices older than 180 days lapse. Nothing is sent without a mail account.
- **Business request.** `PATCH /api/customers/{id}` accepts `business_decision` `approve|reject` (right `beheer`): sets the group to zakelijk or particulier and clears `business_requested_at`. The klantkaart shows the request with the buttons Goedkeuren and Afwijzen. A new request (registration or later) mails the company address (`BusinessRequestNotice`, queued, encrypted).
- **VAT per order.** An order of a customer with a VAT number that is not shifted keeps the number and the check stored on the customer as evidence (`vat_number`, `vat_check`); nothing is asked of VIES while ordering. `POST /api/webshop/orders/{id}/vat-check` (right `beheer`) asks VIES again and renews only the evidence; the VAT of the order never changes and an order with shifted VAT is refused (409).

## Consequences
Additive migration only. The shop must call the stock-alert route from the product page of an article that is out of stock (Node shop thread).

## Accepted limits (review of the back-in-stock notice)
- The notice is not confirmed by the address owner: someone can make a third address receive at most ten one-time mails (per address, throttled per shop key). Double opt-in is the next step if misuse shows up.
- Parallel requests for different articles can take one address a little over the limit of ten; the mail is still one per article and one-time.
- Per round the first 5000 articles with an alert are looked at; more than that many sold-out articles with alerts at the same time is not expected.
