---
titel: Klanten alleen in de webshop, nieuw artikel compleet, prijsvoorstellen op kostprijs
---

## Nieuws
- Webshopklanten kunnen niet meer inloggen op het beheer (/app); hun account staat in de webshop.
- [voorraad] Bij een nieuw artikel of subartikel staan meteen alle blokken klaar, net als bij een bestaand artikel.
- [voorraad] Het artikel toont de kostprijs (inkoop + transport) en de marge daarop in % en per stuk. Prijsbepaling heet nu "Kostprijs × factor".
- [voorraad] Verandert de kostprijs of factor, dan verschijnt een prijsvoorstel met Overnemen of Negeren. De verkoopprijs verandert nooit vanzelf. Alle voorstellen staan onder Artikelen > Prijzen na te kijken.

## Changelog
- Melding: TAK-0170. `RejectCustomerAccount` middleware (403 `customer_account` on the api group for klant-role users, except `api/shop/*`, `api/public/*`); Fortify login refuses klant-role users; SPA forwards to `/account/`.
- Melding: TAK-0166. New article/sub-article screen shows all blocks with a pending card until the draft exists.
- Melding: TAK-0165. Kostprijs = purchase + transport per unit as factor base and margin base; migration 0174 `articles.price_proposal_dismissed_cents`; `PriceProposals` + `GET|POST /api/articles/price-proposals[/accept|/dismiss]`; indirect reprices become proposals; screen Prijzen na te kijken.
