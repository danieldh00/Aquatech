---
titel: Bestelbevestiging webshop gelijk aan de oude app
---

## Nieuws
- [webshop] De bestelbevestiging heeft weer de tekst van de oude webshop: regels met artikelnummer, totalen (zakelijk excl. btw met btw per tarief), verzending, aflever- en factuuradres, je opmerking en onderaan de tekst over het herroepingsrecht.
- [webshop] Bij elke nieuwe webshopbestelling krijgt het bedrijfsadres weer een melding met de gegevens van de bestelling.

## Changelog
- `OrderConfirmationText`: onderwerp en alinea's van mailtypes `order_betaald`/`order_rekening` en de melding aan het bedrijf, woord voor woord als oud `web-orders-mail.js` `sendPlaced`; persoonlijke link alleen voor een gast, antwoorden naar het bedrijfsadres.
- `OrderNoticeMail` (nieuw): melding "Nieuwe webshopbestelling" aan het e-mailadres uit het bedrijfsprofiel.
- `MailTemplate` (nieuw, domein Mail): alinea's vullen en tonen zoals oud `fillParagraphs`/`renderMail`.
- Test: `tests/Unit/Pariteit/BestelmailTest.php` met 80 gouden bestellingen uit de oude app (`scripts/omzetting/pariteit/bestelmail.mjs`).
- Nog niet: de levertijdzin (`{levertijd}`); de nieuwe stack bewaart de verwachte levertijd nog niet bij de bestelling.
