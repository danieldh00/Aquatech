---
titel: Pariteitstest artikelcodes en levermethodes
---

## Changelog
- Pariteitstest: `scripts/omzetting/pariteit/artikelcode-levering.mjs` legt de oude regels voor sprekende artikelcodes (`article-code.js`) en geblokkeerde levermethodes (`delivery-rules.js` `blockedMethods`) vast; `tests/Unit/Pariteit/ArtikelcodeLeveringTest.php` vergelijkt `ArticleCode` en `DeliveryTerms::blockedMethods`. Geen verschillen, behalve de bewuste volgorde van een kale artikelgroepcode.
