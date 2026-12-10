---
titel: Nieuwe categorie aanmaken vanaf het artikel
---

## Nieuws
- [beheer] Op het artikelscherm (bewerken en nieuw artikel) kies je onderaan de keuzelijst Hoofdcategorie of Tweede categorie voor "+ Nieuwe…". Je typt de naam, de categorie wordt aangemaakt en meteen gekozen. Wat je al had ingevuld blijft staan.

## Changelog
- Artikelformulier (`artikelen/categories.js`, `index.html`): optie `+ Nieuwe hoofdcategorie…` en `+ Nieuwe tweede categorie…` (alleen met recht `beheer`) met een naamveld op dezelfde pagina; gebruikt `POST /api/stock/categories` (dubbele naam binnen dezelfde bovenliggende categorie geeft 409). Enter bewaart, Escape annuleert. Melding: TAK-0016.
