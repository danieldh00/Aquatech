---
titel: Nieuwe zakelijke aanmeldingen indelen
---

## Nieuws
- [beheer] Nieuw scherm Klanten > Nieuwe aanmeldingen: zakelijke aanmeldingen uit de webshop met de VIES-controle van het btw-nummer. Tot je indeelt betaalt de klant de normale prijs; met één keuze (Basis staat voorgesteld) en Indelen zet je de klant in de juiste prijsgroep en krijgt hij de mail dat zijn zakelijke account is goedgekeurd.

## Changelog
Prijsafspraken deel 5 (Melding: TAK-0043, ADR 0150): `GET /api/price-agreements/sign-ups`, `POST /api/price-agreements/sign-ups/{customer}` (recht `beheer`); event `BusinessRequested` bij registratie of aanvraag met btw-nummer, listener `PlaceSignUpByVat` (slaat alleen de VIES-uitslag op); scherm `NieuweAanmeldingenView`.
