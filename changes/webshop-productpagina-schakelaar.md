---
titel: Productpagina van de webshop via de nieuwe techniek (schakelaar)
---

## Nieuws
- [beheer] Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek zet je de productpagina aan via de nieuwe app. Hij ziet er precies hetzelfde uit. Uit (standaard) is de oude pagina; terugzetten is de schakelaar weer uit.

## Changelog
- Real `/product/` page behind setting `shopVueProduct` (default off, ADR 0154 addendum, Melding: TAK-0154): nginx `location /product/` to Laravel, `LiveProductPageController` draws with SSR when on, otherwise (and on failure, other methods, other paths) `X-Accel-Redirect: @old_shop` serves the old storefront for the same request. Shop locations include `laravel-fastcgi.conf` without nginx noindex, so the storefront decides indexing. `ProductPageRenderer` shared with the test address.
