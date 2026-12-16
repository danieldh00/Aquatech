# TAK-0048 kennisbank en pagina's, deel 1 en 2 (2026-12-16)

Gedaan: paginamodel uitgebreid in `ContentSanitizer::page` (type, rubriek, intro, cover, publishedOn, codes, categories, column), limiet 300 pagina's, Beheer-editor en -lijst (tab "Kennisbank & pagina's").
Hergebruikt: bestaande pagina-CMS (ADR 0138), geen migratie.
Open: de Node-shop (`hub/`) bewaart de nieuwe velden pas na een kleine wijziging in `shop-content.js` en `api-shop-content.js` (wacht op akkoord eigenaar). Daarna: /kennisbank/, /advies/, nieuwe voet, "Handig om te lezen", sitemap (alle in `storefront*`).
Let op: de shopfeed `GET /api/shop/content` levert alle pagina's in een antwoord; bij veel artikelen een aparte feed overwegen.
