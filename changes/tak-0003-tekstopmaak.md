---
titel: Opmaak in de webshoptekst van een artikel
---

## Nieuws
- [voorraad] De omschrijving in de webshop heeft knoppen voor vet, kop en opsomming en een voorbeeld. Regels met * of - zijn nu ook lijstpunten.

## Changelog
- `frontend/shared/description-format.js` (UMD): `## kop` = h3, `**vet**` = strong, regel met `*`, `-` of `•` = lijstpunt, lege regel = alinea. Productpagina (`detailsSection`), meta-omschrijving, JSON-LD en productfeed gebruiken het (`toHtml`/`toPlain`). Oude teksten blijven werken.
- Artikelscherm: `artikelen/description-editor.js` met opmaakknoppen en voorbeeld onder het veld.
- Melding: TAK-0003
