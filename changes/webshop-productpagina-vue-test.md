---
titel: Testpagina webshop in de nieuwe techniek
---

## Nieuws
- [beheer] Webshop: onder /test/product/<naam>/ staat een testversie van de productpagina, gebouwd met de onderdelen van de nieuwe app. Hij ziet er precies hetzelfde uit als de gewone pagina, staat niet in zoekmachines en de gewone productpagina's blijven ongewijzigd.

## Changelog
- Shop product page as Vue components with Inertia SSR on `/test/product/<slug>/` (ADR 0154, Melding: TAK-0151): storefront view model on internal `/__shop-vm/product/...` (`storefront-vue-model.js`, nginx `:8082` only), Laravel `ProductPageController` (no `web` middleware, headers of the storefront copied, 302 to the old page on failure), SSR container `ssr` (`hub-ssr:13714`), DOM equality test old vs new, servertaak 031 rolls out the compose change.
