# 2026-12-22: Returns per customer type, on account per customer, terms at the checkout

Melding: TAK-0370, TAK-0371, TAK-0372. ADR 0173. Migrations 0658 and 0659.

Done:
- Returns in the shop only for consumers and guests, counted from receipt; staff enter a return on any order; Beheer > Webshop > Retouren.
- On account is a permission on the customer card with an optional maximum; everyone else pays up front, also manual orders and accepted
  quotes; staff register a bank payment.
- One page for shipping and returns with fixed parts, footer links, one checkout tick with recorded moment and text version.

Waits on the owner:
- The text of the page Verzenden en retouren with the headings Verzending, Retourneren and Herroepingsrecht (with the model form). Until
  the withdrawal part is published, the shop keeps using the current page Herroepingsrecht.
- A check of the published Algemene voorwaarden (section Betaling) when the organisation has its own version of that page.
- A legal check of the texts and of asking consumers to pay in full up front.
- Ticking "Op rekening betalen toestaan" for the customers who may keep ordering on account.
