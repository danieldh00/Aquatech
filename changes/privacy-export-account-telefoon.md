---
titel: Privacy-export van een klant met inlogaccount werkt weer
---

## Nieuws
- [klanten] De privacy-export van een klant met een inlogaccount geeft geen foutmelding meer en bevat het telefoonnummer, de tweestapsverificatie en de aanmaakdatum van het account.

## Changelog
`Customer::account` laadt `phone`, `two_factor_confirmed_at` en `created_at`; test met strikte modellen (Melding: TAK-0102).
