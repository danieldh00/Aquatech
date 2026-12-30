---
titel: Productpagina in de webshop laadt sneller
---

## Nieuws
- De productpagina van de webshop laadt een kleinere, even scherpe foto en toont die als eerste.
- [artikelen.volledig] Bestaande afbeeldingen krijgen de kleinere versie na één klik op "Miniaturen aanmaken" bij Artikelen > Import en export. Nieuwe afbeeldingen krijgen hem vanzelf.

## Changelog
Productpagina sneller (Melding: TAK-0594): een middelgrote versie (1100 px, WebP of JPEG) van elke artikelafbeelding op `/artikelfoto/<id>/middel`, gemaakt in de browser zoals de miniatuur; migratie 0683. De hoofdfoto krijgt `fetchpriority="high"`, productafbeeldingen krijgen `width` en `height`, drie lettertypen worden vooraf geladen en alle lettertypen blijven een jaar in de browser. De server leest per verzoek alleen nog de gevraagde versie uit de database.
