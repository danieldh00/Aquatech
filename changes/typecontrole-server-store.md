---
titel: Typecontrole voor server.js en store.js
---

## Nieuws
- [beheer] Een verborgen fout in het uurlijkse onderhoud is hersteld: tijdelijke schema's van afgebroken back-ups en terugzettests werden nooit opgeruimd.
## Changelog
- Typecontrole uitgebreid naar `server.js`, `store.js` en twaalf andere bestanden (baseline van 100 naar 85 bestanden).
- Fix: het opruimen van achtergebleven tijdelijke schema's (`dropStaleScratch`) gebruikte een niet-bestaande variabele (`database`) en faalde elk uur.
- Typebeschrijvingen rechtgezet die niet klopten met de code (levertijden, pakbon per zending, voorraadmeldingen, offerte naar bestelling, bewaking).
