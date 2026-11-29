---
titel: Inloggen telt alleen mislukte pogingen, nieuwe PDF's standaard niet openbaar
---

## Nieuws
- [beheer] Collega's achter dezelfde internetaansluiting sluiten elkaar niet meer buiten bij het inloggen: alleen mislukte pogingen tellen mee.
- [voorraad] Een nieuw toegevoegde PDF bij een artikel staat niet meer meteen als download op de productpagina; zet hem bewust aan met "Downloaden".

## Changelog
- FU-27: `createRateLimiter` kent de optie `refund`; geslaagde logins en de eerste stap van twee stappen tellen niet mee voor de grens per adres; commentaar bijgewerkt. Test `rate-limit-refund.test.js`.
- TE-17: het uurlijkse onderhoud vangt een fout per omgeving af en logt de omgeving.
- BV-18: `itemDocuments.add` bewaart een nieuwe PDF met `public = 0`; tests aangepast.
