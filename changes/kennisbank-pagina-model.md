---
titel: Kennisbank en pagina's beheren
---

## Nieuws
- [beheer] Beheer > Webshop-inhoud heeft nu "Kennisbank & pagina's": maak artikelen, landingspagina's en informatiepagina's met omslagafbeelding, inleiding, publicatiedatum, gekoppelde artikelen en categorieën, en kies in welke kolom van de voet een pagina staat. Zoeken en filteren op soort en stand kan in de lijst. In de webshop staan artikelen op /kennisbank/, landingspagina's op /advies/ en pagina's in de gekozen kolom van de nieuwe voet; een artikel dat aan een product gekoppeld is verschijnt bij dat product onder "Handig om te lezen".

## Changelog
Pagina's in `shop_content` (`page:<slug>`) krijgen de velden `type` (informatie|artikel|landing), `rubriek`, `intro`, `cover`, `publishedOn`, `codes`, `categories` en `column` (voetkolom; zonder kolom beslist de oude voetvlag). `ContentSanitizer::page` en `SaveShopPageRequest` kennen ze, de limiet van 30 pagina's is 300. Beheer: soort/rubriek/omslag/koppelingen/voetkolom in de paginaeditor, lijst met zoeken en filters, drie knoppen voor nieuwe pagina's. Shop (alleen storefront*): `storefront-knowledge-core.js` (zichtbaarheid, adressen, voetkolommen), `storefront-knowledge.js` (overzicht, artikel, advies, landing), routes /kennisbank/, /kennisbank/<rubriek>/, /kennisbank/<rubriek>/<naam>/, /advies/, /advies/<naam>/, voet met kolom Kennisbank en copyright, "Handig om te lezen" op de productpagina en sitemap. Concept en toekomstige publicatiedatum geven 404; /pagina/ toont alleen informatiepagina's. `normalizePage` in shop-content.js bewaart de nieuwe velden (zelfde regels als de PHP-sanitizer). Melding: TAK-0048.
