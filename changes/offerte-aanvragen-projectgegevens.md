---
titel: Offerte aanvragen met projectgegevens
---

## Nieuws
- Een zakelijke klant vult bij "Offerte aanvragen" in de webshop nu projectgegevens in: projectnaam, gewenste leverdatum, leveradres, contactpersoon, opmerking, OFA-aanvraagnummer en eventueel de projectlijst. Het concept in Offertes krijgt die gegevens (bron "Webshop-aanvraag", leveradres en referentie) en de projectlijst krijgt de status "offerte aangevraagd".

## Changelog
Melding: TAK-0044 deel 3a. `POST /api/shop/account/quote-requests` neemt optioneel `project` {name, wish_date, address, contact_name, contact_phone, remark, ofa_number, project_list_id} aan (`QuoteRequests::request`, geen migratie): titel, `reference` (OFA), leveradres en interne notitie "Bron: Webshop-aanvraag"; een lijst van een andere klant geeft 404; de lijst gaat op `offerte_aangevraagd`. Shop: formulier `GET/POST /winkelwagen/offerte/` (`quoteFormPage`, `requestQuote` in `storefront-project-lists.js`); zonder projectgegevens blijft de oude directe aanvraag werken.
