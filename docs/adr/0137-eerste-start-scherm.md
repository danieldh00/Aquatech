# 0137: Eerste start als scherm in de app

Status: aangenomen (2026-12-13, besluit Daniël: de eerste start hoort geen servercommando te zijn).

## Besluit
- Zolang er geen account bestaat en de server `SETUP_CODE` heeft, kan de beheerder het eerste account maken op `/eerste-start` (`POST /api/setup`), zoals de oude app.
- Zonder `SETUP_CODE` blijft het scherm dicht (fail closed). Daarna 404 voor altijd.
- De code wordt met `hash_equals` vergeleken, een foute poging wordt geaudit (zonder code) en de route laat 5 pogingen per 15 minuten toe.
- Tweestapsverificatie volgt bij het eerste inloggen (verplicht, ADR 0013); het scherm zet geen sessie.
- `auth:create-owner` blijft als terugval; beide delen `OwnerSetup`.

## Gevolgen
Nieuwe installaties zetten `SETUP_CODE` in de omgeving en halen hem er na de eerste start weer uit (kan, hoeft niet: het scherm sluit zichzelf).
