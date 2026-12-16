---
titel: Kennisbank en pagina's beheren
---

## Nieuws
- [beheer] Beheer > Webshop-inhoud heeft nu "Kennisbank & pagina's": maak artikelen, landingspagina's en informatiepagina's met omslagafbeelding, inleiding, publicatiedatum, gekoppelde artikelen en categorieën, en kies in welke kolom van de voet een pagina staat. Zoeken en filteren op soort en stand kan in de lijst. De pagina's verschijnen in de webshop zodra die kant klaar is.

## Changelog
Pagina's in `shop_content` (`page:<slug>`) krijgen de velden `type` (informatie|artikel|landing), `rubriek`, `intro`, `cover`, `publishedOn`, `codes`, `categories` en `column` (voetkolom; zonder kolom beslist de oude voetvlag). `ContentSanitizer::page` en `SaveShopPageRequest` kennen ze, de limiet van 30 pagina's is 300. Beheer: soort/rubriek/omslag/koppelingen/voetkolom in de paginaeditor, lijst met zoeken en filters, drie knoppen voor nieuwe pagina's. Melding: TAK-0048 (deel 1 en 2).
