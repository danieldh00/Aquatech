---
titel: Voorbereid: een echte Hub naast de testomgeving
---

## Nieuws
- [beheer] Er kan nu een echte Hub naast de testomgeving op dezelfde server draaien. Die begint met de artikelen, leveranciers, prijzen en instellingen van de testomgeving, zonder testklanten en testbestellingen.
- [beheer] Staat de module Webshop uit, dan opent het hoofdadres meteen de Hub en zijn de winkelpagina's niet te vinden.

## Changelog
- `aquatech-servertaken productie` makes the stack `hub-prod` next to `hub-test` on the VPS, and servertaak 0030 fills it once (`startgegevens:exporteren` | `startgegevens:inlezen`) and makes the first account (ADR 0192).
- With two stacks the fixed command of the VPS handles both; backup and disk units of a production stack with its own database get the prefix `hub-prod`.
- Shop pages follow the module Webshop (`CloseShopPages`): off means `/` redirects to `/app/` and a shop page is a 404.

Melding: TAK-0625
