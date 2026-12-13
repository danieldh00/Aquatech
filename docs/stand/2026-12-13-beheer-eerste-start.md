# Eerste-start-scherm (2026-12-13)

- `/eerste-start` (SPA) + `GET|POST /api/setup`; ADR 0137. Dicht zodra er een account is of zonder `SETUP_CODE`.
- Tests: open/dicht, juiste code, foute code (geen account, audit zonder code), account bestaat (404), zwak wachtwoord, limiet van 5 pogingen.
- Server: `SETUP_CODE` in de omgeving zetten voor een verse installatie; niet nodig voor bestaande.
