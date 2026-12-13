---
titel: Voorraad van onbetaalde en openstaande bestellingen komt vanzelf vrij
---

## Nieuws
- [beheer] Een onbetaalde online bestelling houdt de voorraad 30 minuten vast, een bestelling op rekening het aantal dagen dat je bij Beheer > Webshop > Betalen instelt. Daarna komt de voorraad vrij; de bestelling blijft staan en de voorraad wordt opnieuw vastgelegd zodra de klant naar de betaalpagina gaat of betaalt.

## Changelog
Voorraadhold per bestelling (`stock_hold_until`, `reserved_until`, `reservation_released_at`, migratie 0524), ronde `webshop-voorraad-vrijgeven` elke 5 minuten (`OrderReservations`), instelling `account_hold_days` in `shopPaymentOptions` (ook uit de oude `accountHoldDays`), betalingsherinnering controleert bij het claimen opnieuw dat de bestelling onbetaald is. ADR 0138.
