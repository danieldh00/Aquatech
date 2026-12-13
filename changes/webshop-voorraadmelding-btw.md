---
titel: Voorraadmelding, zakelijke aanvraag beantwoorden en btw-nummer opnieuw controleren
---

## Nieuws
- [beheer] Een zakelijke aanvraag van een klant beantwoord je op de klantkaart met Goedkeuren of Afwijzen. Een nieuwe aanvraag komt ook per mail binnen op het bedrijfsadres.
- [beheer] In het orderdetail zie je het btw-nummer van de klant met de VIES-uitkomst en controleer je het opnieuw. De btw van de bestelling verandert daardoor niet.
- [beheer] In het orderdetail staat tot wanneer de voorraad van een openstaande bestelling vastligt.

## Changelog
Voorraadmelding (`shop_stock_alerts`, migratie 0525, `POST /api/shop/stock-alerts`, ronde `webshop-voorraadmelding` elke 15 min), `business_decision` op `PATCH /api/customers/{id}` plus melding aan het bedrijfsadres (`BusinessRequestNotice`), btw-bewijs op bestellingen zonder verlegging en `POST /api/webshop/orders/{id}/vat-check`. ADR 0139.
