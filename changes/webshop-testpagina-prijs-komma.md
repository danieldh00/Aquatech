---
titel: Prijs met komma op de testpagina van de webshop
---

## Nieuws
- [beheer] Webshop: de testpagina onder /test/product/<naam>/ toont prijzen weer met een komma (€ 0,36), net als de gewone productpagina.

## Changelog
- Shop test page (`/test/product/`): amounts formatted with `en-US` rules and swapped separators, because the Alpine Node in the SSR container has English ICU data only and `nl-NL` fell back to a decimal point (Melding: TAK-0151).
