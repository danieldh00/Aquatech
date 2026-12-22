# Offertes
Staff make quotes from templates with lines, options, discount, deposit and margin, send them by mail or PDF, and track status until accepted.
Where: frontend/src/views/offertes/, backend/app/Domains/Quotes/QuoteTemplates.php, backend/app/Domains/Quotes/, backend/app/Domains/Quotes/QuoteMargin.php, frontend/src/components/quotes/
ADR: 0070, 0112, 0172

Handel or Installatie, posts, labour, travel and crew: see quote-installation.md.

Discount per line (TAK-0079, migration 0322): `quote_lines.discount_type|discount_bp|discount_cents` (percentage in basis points or amount in cents off the unit price). `unit_price_cents` stays the gross price; `Quotes/LineDiscount` gives the net price per unit (rounded to a cent, never below zero) and `amount_cents` = quantity x net price. `QuoteMath`, `QuoteMargin`, preview, retotal and the quote version use it; the discount of the whole quote comes after the line discounts. In the editor the field "Korting" takes `10%` or `2,50` (per unit). The PDF and the public quote get the columns Korting and Netto only when a line has a discount (hidden with layout "totaal"). The invoice, order and work order made from the quote carry the net unit price (their totals and margin are right); their own screens do not show the gross price and discount separately yet.
