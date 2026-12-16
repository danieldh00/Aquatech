# Offerte aanvragen en contact
Shop visitors request a quote for their cart, which staff receive as a draft quote, or send a message from the contact page to the right department.
Where: backend/app/Domains/Webshop/QuoteRequests/, backend/app/Domains/Webshop/Contact/
ADR: 0094, 0124
Business customers on the API shop get a form with project fields (name, wish date, delivery address, contact, remark, OFA number, project list) before the request; they land on the draft quote (title, reference, delivery address, internal note "Bron: Webshop-aanvraag") and the list gets status `offerte_aangevraagd`. Shop: `hub/backend/src/webshop/storefront-project-list-pages.js` (`quoteFormPage`), route `/winkelwagen/offerte/`.
