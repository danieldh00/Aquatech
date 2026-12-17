---
titel: Mijn profiel en Mijn bestelling netter ingedeeld
---

## Nieuws
- In de webshop staan de blokken van Mijn profiel op een breed scherm naast elkaar, en de pagina van een bestelling is overzichtelijker: regels links, aflevering en betaling rechts.

## Changelog
Layout only. `AccountProfile.vue`: three `.profile-block` cards in `.profile-grid` (3 columns from 900 px). `orderPage()` in `storefront-order-pages.js`: `.order-layout` with the lines card and an aside (Aflevering, Betaling en status, dropshipping); status shown as pill. New CSS at the end of `storefront.css`. Same content and forms as before.
