---
titel: Webshop in nieuwe techniek staat standaard aan, aantalveld niet meer dubbel
---

## Nieuws
- Webshop: alle pagina's in de nieuwe techniek staan nu standaard aan, zonder dat je iets hoeft in te stellen.
- Webshop: na het wisselen tussen incl. en excl. btw stond er op de productkaarten een tweede aantalveld en was de knop "In winkelwagen" afgekapt. Dat is hersteld.

## Changelog
- Settings `shopVueProduct|Browse|Search|Cart|Contact|Wholesale|Cms|Home|Account` default to on (Melding: TAK-0178); a value saved in Beheer still wins, so the switches stay an emergency off. `btw-wissel.js` no longer morphs `.card-order` forms: `kaartaantal.js` wraps the quantity field in buttons and the morph added a second plain field next to it. Test in `vat-switch.test.ts`.
