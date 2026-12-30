---
titel: WordPress-shop reageert meteen op kliks
---

## Changelog
- De WordPress-shop op de VPS toont geen laadscherm van het thema meer over de pagina, en de winkelmelding staat boven de header in plaats van over logo, winkelwagen en menu (`ops/wpshop/wordpress/bezoek.php`). Bezoekers met een cookie van Clarity of Leadinfo, of die de melding hebben weggeklikt, krijgen pagina's weer uit de paginacache. Servertaak 0024 leegt die cache na nieuwe instellingen (Melding: TAK-0586).
