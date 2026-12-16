---
titel: Zoekwoorden in de Excel-export en zoekvolgorde in de webshop
---

## Nieuws
- De Excel-export van artikelen heeft een kolom Zoekwoorden met de zoekwoorden van de webshop (alleen ter info).
- In de webshop staat een artikel waarvan de naam het zoekwoord bevat nu boven een artikel dat er alleen via een zoekwoord of oud nummer bij past.

## Changelog
Melding: TAK-0039. Export: kolom `Zoekwoorden` (info-kolom, niet ingelezen; `ArticleExport`, `ArticleImport::INFO_HEADINGS`). Shopzoeken (`hub/backend/src/webshop/search.js`): `wordScore` geeft een treffer in naam, code of categorie 5 punten meer dan dezelfde treffer in een alias (zoekwoord of oud nummer); aliases blijven doorzoekbaar.
