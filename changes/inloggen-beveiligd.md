---
titel: Inloggen beter beveiligd tegen raden en verplicht nieuw wachtwoord
---

## Nieuws
- Na herhaald mislukt inloggen moet je steeds langer wachten voor je het opnieuw kunt proberen. Bij IPv6 telt het hele netwerk van het adres (/64) als één bezoeker.
- Heeft een beheerder je account aangemaakt of je wachtwoord opnieuw gezet, dan kun je eerst alleen een nieuw wachtwoord kiezen. Daarna werkt de app weer als gewoon.

## Changelog
Melding: TAK-0066. API: `LoginDelay` (stijgende wachttijd per account+bezoeker en per bezoeker na 5 resp. 20 mislukte pogingen, 60 s oplopend tot 15 min; IPv6 per /64), middleware `DelayFailedLogins` op de inlogroute (429 `login_delayed`, `Retry-After`), `RecordLoginDelay` telt `Failed` en wist het account bij een geslaagde login. De limiters `login`, `fortify` en `two-factor` gebruiken dezelfde bezoeker. `RequirePasswordChange` (api-groep, vóór de 2FA-poort): 403 `password_change_required` voor een gebruiker met `must_change_password`, behalve `account.me`, `status` en het thema; `UpdateUserPassword` wist de vlag. `/api/me` geeft `must_change_password`. Frontend: de routegids stuurt naar Beveiliging, kaart Wachtwoord toont een melding.
