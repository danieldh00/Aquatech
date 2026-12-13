---
titel: Retourmails webshop gelijk aan de oude app
---

## Nieuws
- [beheer] De mails bij een retour hebben weer de tekst van de oude webshop: ontvangen, goedgekeurd (met retouradres), afgewezen (met reden) en afgehandeld (met de creditnota), met per artikel het artikelnummer en wat wel en niet is goedgekeurd. De melding aan het bedrijf noemt reden en toelichting.

## Changelog
- `ReturnText`: onderwerp en alinea's van mailtypes `retour_ontvangen`, `retour_goedgekeurd`, `retour_afgewezen`, `retour_afgehandeld` en de melding aan het bedrijf, woord voor woord als oud `web-returns-mail.js`.
- `ReturnStatusMail` rendert die alinea's (`MailTemplate`), antwoorden gaan naar het bedrijfsadres. De zin over het terugbetaalde bedrag (stond niet in de oude mail) is weg.
- Test: `tests/Unit/Pariteit/RetourmailTest.php` met 80 gouden retouren uit de oude app (`scripts/omzetting/pariteit/retourmail.mjs`).
