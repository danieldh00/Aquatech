# Offertes
Staff make quotes from templates with lines, options, discount, deposit and margin, send them by mail or PDF, and track status until accepted.
Where: frontend/src/views/offertes/, backend/app/Domains/Quotes/QuoteTemplates.php, backend/app/Domains/Quotes/, backend/app/Domains/Quotes/QuoteMargin.php, frontend/src/components/quotes/
ADR: 0070, 0112, 0172

Handel or Installatie, posts, labour, travel and crew: see quote-installation.md. Payment in instalments: see quote-payment-moments.md.

Discount per line (TAK-0079, migration 0322): `quote_lines.discount_type|discount_bp|discount_cents` (percentage in basis points or amount in cents off the unit price). `unit_price_cents` stays the gross price; `Quotes/LineDiscount` gives the net price per unit (rounded to a cent, never below zero) and `amount_cents` = quantity x net price. `QuoteMath`, `QuoteMargin`, preview, retotal and the quote version use it; the discount of the whole quote comes after the line discounts. In the editor the field "Korting" takes `10%` or `2,50` (per unit). The PDF and the public quote get the columns Korting and Netto only when a line has a discount (hidden with layout "totaal"). The invoice, order and work order made from the quote carry the net unit price (their totals and margin are right); their own screens do not show the gross price and discount separately yet.

Saving and actions (Melding: TAK-0383): mail, link, status, copy, archive, PDF, Excel and invoice first save what was typed (`flush` in `useQuoteEditor`); when that fails the action does not run and says so. Lines keep their real VAT rate with "Btw verlegd"; the choice shows while `reverse_charge_allowed` (approved foreign VAT number of the customer, `CustomerDirectory::reverseChargeAllowed`) is true, also after reopening (Melding: TAK-0434); `Quote::vatRateOf` gives 0 where the quote is read. A deposit percentage is 1 to 90. The final invoice is refused while a deposit invoice is still a draft (`deposit_draft`) and when there is nothing left to invoice (`nothing_to_invoice`).
Safe saving (Melding: TAK-0524):
- Leaving the quote first saves what is waiting (`settle`). Only what cannot be saved (unreadable number, instalments not 100%, refused by the server) gets the question "Niet-opgeslagen wijzigingen". Closing the tab asks while anything is unsaved.
- The quote carries `draft_version` (`QuoteBook::draftVersion`: everything the screen edits; `version` is what the customer sees). A save with an older one gives 409 `changed_elsewhere` with "Opnieuw laden". A caller without it saves as before.
- An answer of an action that comes in after another quote was opened is ignored by the screen.
- Another customer on a quote with calculated article prices asks "Prijzen opnieuw berekenen?"; typed prices stay.
- An option from a template starts switched off. Shipping costs keep following the lines after a link, mail or status change.
Follow-through (Melding: TAK-0541):
- `QuoteStates`: states that follow from dates and from what was made of the quote, as `status` of the list: `verloopt` (within 7 days), `verlopen`, `opvolgen` (accepted, no order, work order or invoice yet). `/app/offertes?status=opvolgen` opens the list on it, over all users. The dashboard tasks use the same class.
- `QuotePriceUpdate`: `GET /api/quotes/{id}/prices` says how many article prices of a concept differ from today's, `POST` puts them on it. Typed prices and packaging prices stay. Nothing changes without the button.
- `POST /api/quotes/extend`: selected quotes valid for the usual number of days from today; answered quotes are skipped and named.
- Deleted quotes: archive filter "Verwijderd" (right `offertes.volledig`) with "Terughalen". The link stays withdrawn.
- A removed line comes back in its place with "Ongedaan maken", until the next one is removed.
- The margin comes with the preview answer (one request), only with `gegevens.marges` and the module Nacalculatie. `POST /api/quotes/margin` is gone.
- A sent quote with a live link says that the customer sees every change, with "Terug naar concept".
