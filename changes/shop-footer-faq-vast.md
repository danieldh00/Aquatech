---
titel: Veelgestelde vragen in de voet en voet blijft onderaan
---

## Nieuws
- Onder Klantenservice in de voet van de webshop staat nu een link naar Veelgestelde vragen.
- Op korte pagina's (zoals Pagina niet gevonden) staat de voet nu onderaan het scherm.

## Changelog
Voet: link `pagina/veelgestelde-vragen/` in ShopFooter.vue. Sticky footer in storefront.css: body flex-kolom met min-height 100vh, `#app` display contents, `.shop-main` flex 1. De pagina zelf bestaat alleen als hij in Beheer > Webshop-inhoud is aangemaakt (slug `veelgestelde-vragen`); anders blijft het een 404.
