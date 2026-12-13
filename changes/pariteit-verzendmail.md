---
titel: Verzendmail webshop gelijk aan de oude app
---

## Nieuws
- [beheer] De verzendmail van de webshop heeft weer de tekst van de oude webshop: wat er in de zending zit (met artikelnummer), de volgcode, het ophaaladres bij afhalen en bij een deellevering wat nog op backorder staat, met de verwachte datum als die bekend is.

## Changelog
- `ShipmentText`: onderwerp en alinea's van mailtypes `verzonden`, `verzonden_volgcode`, `klaar_ophalen` en de `deel_`-varianten, woord voor woord als oud `web-orders-mail.js` `sendShipment`. Bewust anders: pallet en eigen bezorging noemen geen DPD en beloven geen volgcode.
- `ShipmentMails`: backorderregels met verwachte datum (`IncomingDeliveries`), ophaaladres uit het bedrijfsprofiel, persoonlijke link alleen voor een gast, antwoorden naar het bedrijfsadres.
- Test: `tests/Unit/Pariteit/VerzendmailTest.php` met 90 gouden zendingen uit de oude app (`scripts/omzetting/pariteit/verzendmail.mjs`).
