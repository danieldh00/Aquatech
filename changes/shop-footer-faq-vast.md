---
titel: Veelgestelde vragen in de voet en voet blijft onderaan
---

## Nieuws
- Onder Klantenservice in de voet van de webshop staat nu een link naar Veelgestelde vragen.
- De pagina Veelgestelde vragen wordt automatisch aangemaakt (antwoorden uit de voorwaarden en het herroepingsrecht); je kunt hem in Beheer aanpassen.
- Op korte pagina's (zoals Pagina niet gevonden) staat de voet nu onderaan het scherm.

## Changelog
Voet: link `pagina/veelgestelde-vragen/` in ShopFooter.vue. Sticky footer in storefront.css: body flex-kolom met min-height 100vh, `#app` display contents, `.shop-main` flex 1. Migratie 0645 maakt de gepubliceerde pagina `veelgestelde-vragen` (FAQ-blok) voor elke organisatie met shop_content, alleen als hij nog niet bestaat; voorheen was dit een 404 tot iemand hem in Beheer schreef.
