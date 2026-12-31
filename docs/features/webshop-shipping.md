# Verzenden en levermethodes
Admins set carriers, shipping rates, free-shipping limits and pickup, and restrict delivery methods and delivery times per category or article.
Where: frontend/src/views/webshop/VerzendenView.vue, frontend/src/views/webshop/LevermethodesView.vue, backend/app/Domains/Webshop/ShippingSettings.php, backend/app/Domains/Webshop/DeliveryTerms.php, backend/app/Domains/Articles/DeliveryRules.php, frontend/src/components/articles/ArticleDelivery.vue (card on the article screen, API /api/articles/{id}/delivery)
ADR: 0093, 0123
See also: shipping-classes.md (shipping class per article, on the same Verzenden screen).

## Lead times in working days (Melding: TAK-0633)
- Every lead time in the shop counts working days. `ShippingSettings` always answers `day_type` working; an older value "calendar" keeps its number. Only the supplier's lead time and the date of a purchase order are calendar days (x 5/7, rounded up, on the product page).
- One sentence everywhere: `ShippingQuote::leadSentence` ("Leverbaar in 5-10 werkdagen", "Direct", "Levertijd op aanvraag"). An order keeps the words of the moment it was placed (`web_orders.eta`).
- Order: the lead time of "In nalevering", then the article's own lead time, then the method (`ArticleDirectory::deliveryTerms`). The cart and the checkout take the slowest line. Goods still to deliver without an expected date show it too (account, order page, shipment mail).
- The "?" behind a lead time: one text (`shipping.lead_help`, Beheer > Webshop > Verzenden, empty = the standard text). `LeadTime.vue` puts it behind any text with "werkdag(en)", never inside a link; not in mails and PDFs. A script that replaces a part of the page fires `shop:updated`, so `uitleg.js` binds the new buttons.
- No date is worked out from a lead time, so there is no calendar of public holidays.
