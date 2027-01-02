---
titel: Webshop past op elke telefoon
---

## Nieuws
- De webshop schuift op een telefoon niet meer opzij. Lange bestandsnamen, titels en codes lopen door op de volgende regel, ook bij Downloads op de productpagina.
- In de winkelwagen staat de knop "Wijzig" er niet meer. Een ander aantal wordt al vanzelf opgeslagen.

## Changelog
Geen webshoppagina is nog breder dan een telefoon (Melding: TAK-0657). Lange woorden breken af, flex- en gridblokken mogen krimpen en de verborgen knop "Wijzig" in de winkelwagen neemt geen plaats meer in. De e2e-test `shop-width.spec.ts` tekent alle soorten webshoppagina's op 360 en 390 px, ook met een woord van 150 tekens in elke tekst.
