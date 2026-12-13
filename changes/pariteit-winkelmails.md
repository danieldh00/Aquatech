---
titel: Voorraadmelding, betalingsherinnering en accountmails gelijk aan de oude app
---

## Nieuws
- [beheer] De mail "weer op voorraad", de betalingsherinnering van een onbetaalde webshopbestelling en de accountmails (e-mailadres bevestigen, nieuw wachtwoord, klantaccount staat klaar) hebben weer de tekst van de oude app.
- [beheer] De betalingsherinnering noemt weer het bedrag en tot wanneer de artikelen gereserveerd zijn of de bestelling nog afgerekend kan worden; een antwoord komt bij het bedrijfsadres.
- [klanten] Een klant die je uitnodigt krijgt weer de mail "Je klantaccount staat klaar" met de naam van je bedrijf, in plaats van de mail voor medewerkers.

## Changelog
- `StockAlertText`, `OrderPaymentReminderText`, `AccountMailText` (nieuw): onderwerp en alinea's van de mailtypes `weer_op_voorraad`, `betalingsherinnering`/`betalingsherinnering_mislukt` en `account_bevestigen`/`account_wachtwoord`/`account_uitnodiging`, woord voor woord als oud `web-orders-mail.js` en `shop-accounts.js`.
- `OrderPaymentReminderMail`: tekst uit `OrderPaymentReminderText` (veilige naam, bedrag, reservering tot "13 december 2026 om 21:05" in Amsterdamse tijd, na vrijgeven "zolang de voorraad strekt", mislukte betaling eigen aanhef), reply-to bedrijfsadres. Een online bestelling is afrekenbaar tot plaatsen + bewaartijd, zoals oud `reservedUntilOf`.
- `AccountMail` heeft soort `invite`; `Invitation::sendCustomer` stuurt die bij Klanten > Uitnodigen. Medewerkers houden de mail "wachtwoord instellen".
- Ongebruikte vertaalsleutels `webshop.mail_verify_*`, `mail_reset_*`, `mail_stock_alert_*`, `mail_reminder_*` weg.
- Test: `tests/Unit/Pariteit/WinkelmailsTest.php` met 120 gouden gevallen uit de oude app (`scripts/omzetting/pariteit/winkelmails.mjs`).
