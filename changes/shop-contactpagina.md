---
titel: Contactpagina in de webshop
---

## Nieuws
- De webshop heeft een contactpagina (`/contact/`) met een navy balk om direct te bellen of te mailen en een formulier eronder. Het bericht komt als mail binnen op het bedrijfsadres; met Beantwoorden reageer je direct aan de klant. De link Contact in de voet gaat nu naar deze pagina.
- Het formulier is beschermd tegen spam: een onzichtbaar lokveld, een minimale invultijd, een limiet per bezoeker en (als hij aan staat) de onzichtbare captcha. Er wordt niets bewaard.

## Changelog
- Webshop: pagina `GET /contact/` (`contactPage` in storefront-pages.js, stijl `.contact-*` in storefront.css) en `POST /contact/` in storefront.js: andere site 403, limiet 5 per bezoeker per uur, lokveld `website` (nep-bevestiging), invultijd uit het verborgen veld `opened` (minder dan 2,5 s = 422), captcha-actie `contact` (ACTIONS in beveiliging/captcha.js), dan `contact.send`. Eigen stand: `webshop/contact.js` mailt naar `quoteProfile.email` met de bezoeker als antwoordadres, audit `webshop_contactbericht` (alleen het onderwerp). API-stand: `webshop/api-contact.js` stuurt het bericht met `form_ms` naar `POST /api/shop/contact` van de nieuwe stack (SpamGuard, Graph). De voetlink Contact en de sitemap wijzen naar `contact/`. Test: `shop-contact.test.js`. Melding: TAK-0032.
