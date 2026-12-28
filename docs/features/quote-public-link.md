# Digitale offerte (openbare link)
Customers open a quote from a link without an account, read it, accept or decline it and sign.
Where: frontend/src/views/offertes/OpenbareOfferteView.vue, backend/app/Domains/Quotes/Http/PublicQuoteController.php, backend/app/Domains/Quotes/QuoteLink.php
ADR: 0070, 0175
The staff API only returns the address of the link (`share.url`) to a user with `offertes.versturen`; others see that a link exists, not where (TAK-0376).
A concept has no page. Signing needs a total that belongs to the options on the screen: when it cannot be calculated the page offers "Opnieuw proberen" (Melding: TAK-0383).
General terms (TAK-0400): Offertes > Instellingen holds a PDF per kind, with versions (`Quotes/Terms/`, table `quote_terms_files`, max 2 MB). It goes along with every quote mail, the PDF gets an editable line about it, and the online quote (link, portal, shop account) opens it next to the required checkbox. The accepted version and moment are kept in `acceptance.terms_file` and shown on the quote, order and work order; replacing the file never changes an old acceptance. Without a file the send dialog warns.
What is missing or fails after "Akkoord geven" or "Offerte afwijzen" shows right above that button. The page takes the header and accent colour of the documents of the quote's kind (`company.header_color`, `accent_color`), set through the CSSOM (Melding: TAK-0431).
When the quote changed while the customer was reading, the answer is refused and the page shows the new version in place, with the chosen options kept and terms and signature asked again. The token is only in memory, so after a reload the page points to the link in the mail (Melding: TAK-0524).
