---
titel: Gebruiker verwijderen of uitloggen en sleutels testen
---

## Nieuws
- [beheer] Bij Gebruikers kun je een account nu overal uitloggen of definitief verwijderen (met je eigen wachtwoord).
- [beheer] Bij Instellingen en Captcha en spam staat weer een knop Sleutel testen voor de AI-sleutel en de captcha-sleutel.

## Changelog
- `DELETE /api/team/users/{user}` (wachtwoord, nooit het eigen account of de laatste beheerder; verwijzingen worden door de database leeggemaakt) en `POST /api/team/users/{user}/logout`.
- `POST /api/admin/settings/test-ai` (leest alleen modelgegevens, kost niets) en `POST /api/admin/captcha/test`.
- Beheer-schermen laden uit een eigen chunk (`screens-beheer.ts`): hoofdbundel van 50,0 naar 47,1 KB.
