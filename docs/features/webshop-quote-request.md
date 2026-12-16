# Offerte aanvragen en contact
Shop visitors request a quote for their cart, which staff receive as a draft quote, or send a message from the contact page to the right department.
Where: backend/app/Domains/Webshop/QuoteRequests/, backend/app/Domains/Webshop/Contact/
ADR: 0094, 0124
Business customers on the API shop get a form with project fields (name, wish date, delivery address, contact, remark, OFA number, project list) before the request; they land on the draft quote (title, reference, delivery address, internal note "Bron: Webshop-aanvraag") and the list gets status `offerte_aangevraagd`. Shop: `hub/backend/src/webshop/storefront-project-list-pages.js` (`quoteFormPage`), route `/winkelwagen/offerte/`.
The quote has `source = webshop` (migration 0622, set once at creation): Verkoop > Offertes filters on it (`GET /api/quotes?source=webshop`), shows "Concept – te beoordelen" and a note with the project facts on top of the editor. Prices, margin, valid until, send and reject are the normal quote editor.
