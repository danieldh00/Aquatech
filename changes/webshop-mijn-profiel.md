---
titel: Mijn profiel in de webshop
---

## Nieuws
- Webshop: klanten hebben nu Mijn profiel in de webshop zelf (knop op Mijn account). Daar wijzig je je naam en telefoonnummer, je e-mailadres (met je huidige wachtwoord; je krijgt een bevestigingslink op het nieuwe adres en een melding op het oude) en je wachtwoord (je wordt dan op je andere apparaten uitgelogd).
- Webshop: de link *Mijn profiel* bij het afrekenen gaat nu naar Mijn profiel in de webshop.

## Changelog
- Mijn profiel for shop customers at `/account/profiel/` (Melding: TAK-0172), new stack only: `ProfilePageController` + `EmailChangePageController` (`/account/profiel/e-mail/`), `ShopProfile` (session from the storefront cookie, own account, customers only), Vue `AccountProfile.vue`/`AccountEmailChange.vue` via `Shop/AccountPage` (SSR, layout borrowed from the `e-mail-bevestigen/` view model, query not forwarded), nginx `location ^~ /account/profiel/`. Cross-site forms refused (Sec-Fetch-Site/Origin), limits per account and visitor, audit events, mail templates `account_email_change` and `account_email_change_notice`. `ShopPageRenderer::render()` takes an optional model transform.
- Old storefront: Mijn account shows *Mijn profiel* (`profiel/`) for customers; the checkout e-mail hint links to `../account/profiel/`.
