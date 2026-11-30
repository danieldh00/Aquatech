---
titel: Klanten uitnodigen alleen door een beheerder
---

## Nieuws
- [beheer] Een uitnodiging naar een klant sturen kan alleen nog een beheerder.

## Changelog
- BV-11: `POST /api/customers/:id/invite` en `invite: true` bij het aanmaken van een klant vragen het recht `beheer`; het kaartje Toegang meldt dat voor anderen. Voorkomt dat een medewerker een eigen adres bij een klant zonder inlog zet en zichzelf de wachtwoordlink stuurt.
