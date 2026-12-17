---
titel: Prijs met komma op de testpagina van de webshop
---

## Nieuws
- [beheer] Webshop: de testpagina onder /test/product/<naam>/ toont prijzen weer met een komma (€ 0,36), net als de gewone productpagina.

## Changelog
- App image: `icu-data-full` added, because Alpine ships English ICU data only and the SSR container (and PHP intl) fell back to a decimal point for `nl-NL`; smoke test checks Dutch number formatting in the `ssr` container (Melding: TAK-0151).
