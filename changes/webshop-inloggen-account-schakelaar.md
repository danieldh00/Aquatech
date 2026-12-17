---
titel: Inloggen en Mijn account van de webshop via de nieuwe techniek (schakelaar)
---

## Nieuws
- [beheer] Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek zet je inloggen, registreren, wachtwoord vergeten, Mijn account en Mijn bestellingen aan via de nieuwe app. Alles ziet er precies hetzelfde uit en werkt hetzelfde. Uit (standaard) is het de oude pagina; terugzetten is de schakelaar weer uit. Proberen kan altijd op /test/inloggen/.
- Webshop: klanten zien in Mijn account geen knoppen meer naar de planner, het portaal en het profiel in de app.

## Changelog
- Account pages behind setting `shopVueAccount` (default off, ADR 0154 addendum, Melding: TAK-0168): nginx regex locations for `/inloggen/`, `/registreren/`, `/wachtwoord-vergeten/`, `/wachtwoord-herstellen/`, `/e-mail-bevestigen/`, `/account/`, `/bestellingen/` (and `/test/…`) to Laravel; `LiveAccountPageController` draws `Shop/AccountPage` with SSR when on, otherwise (and on failure, POST, `offerte.pdf`, deeper paths) `X-Accel-Redirect: @old_shop`. View models `storefront-vue-account-model.js` on `/__shop-vm/<address>`; the old GET routes became `accountRoute`/`sendAccount`. Login page timed in `shop-ssr-snelheid`.
- Mijn account: Naar de planner and Mijn profiel only for staff, Mijn portaal removed (Melding: TAK-0170).
