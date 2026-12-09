---
titel: Blokken in het artikelscherm inklapbaar
---

## Nieuws
- [voorraad] In het artikelscherm klap je de blokken Producttekst, PDF's van de leverancier en Subartikelen open en dicht met een klik op de kop. De kop toont een korte samenvatting. Een leeg blok staat open, de rest is standaard ingeklapt en je keuze wordt onthouden.

## Changelog
- `frontend/artikelen/collapsible.js` (+ CSS): kop als knop (`aria-expanded`), samenvatting uit de tabelrijen/tekst, keuze per gebruiker in localStorage (`aquatech_artikel_blok:<gebruiker>:<blok>`). `ArtikelenCollapsible.attach(section, summarize)` is bruikbaar voor andere blokken.
- Melding: TAK-0006
