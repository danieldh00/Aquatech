---
titel: Eerste start in het scherm in plaats van op de server
---

## Nieuws
- [beheer] Bij een nieuwe installatie maak je het eerste account nu in een scherm aan, met de setupcode van de server. Daarna stel je bij het eerste inloggen de tweestapsverificatie in.

## Changelog
- `GET /api/setup` (is het scherm open) en `POST /api/setup` (code, naam, e-mail, wachtwoord): alleen zolang er geen account bestaat en de server `SETUP_CODE` heeft; anders 404. Foute code: 422 en audit `owner.setup_refused` (nooit de code zelf); 5 pogingen per 15 minuten.
- `auth:create-owner` blijft als terugval; beide gebruiken `OwnerSetup` (één transactie met slot).
- Scherm `/eerste-start`; de inlogpagina stuurt er naartoe zolang het open is.
