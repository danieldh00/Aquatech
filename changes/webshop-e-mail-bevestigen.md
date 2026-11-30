---
titel: Webshopaccount pas actief na bevestigen e-mailadres
---

## Nieuws
- Wie zich in de webshop registreert, krijgt eerst een mail met een bevestigingslink. Inloggen kan pas daarna. Dit geldt zodra een mailserver en het webadres van de shop zijn ingesteld; tot die tijd werkt registreren zoals voorheen.
- Een bestaande klant die zijn e-mailadres nog niet heeft bevestigd, krijgt bij het inloggen een nieuwe link en kan na het bevestigen weer verder.

## Changelog
- Aanvalsanalyse 1.50.4, AV-02: `shop-accounts.js` `register` start geen sessie meer en stuurt de bevestigingslink (`pendingVerification`, pagina `checkMailPage`); zonder mailserver of `shopPayment.publicUrl` werkt registreren als voorheen (meteen ingelogd; shop nog niet live, besluit Daniël 2026-11-30). `needsVerification` (klantrol in de hoofdtenant, e-mailadres, `email_verified_at` leeg, bevestigen mogelijk) weigert het inloggen in de winkel en via `/app/api/auth/login` (403 `email_unverified`) en stuurt binnen de limiet een nieuwe link (`refuseUnverified`, audit `inloggen_geweigerd` met reden `e-mail_onbevestigd`). Na het bevestigen verwijst de pagina naar Inloggen.
- Noodschakelaar `SHOP_EMAIL_VERIFICATION=0` (omgeving) herstelt het oude gedrag; de testhulp zet hem standaard uit, `test/shop-email-verification.test.js` zet hem aan.
