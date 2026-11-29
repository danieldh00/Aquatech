---
titel: Plannerplan weigert onveilige id's en kleuren
---

## Nieuws
- Een ingediende of opgeslagen tekening met vreemde tekens in id's of zonekleuren wordt geweigerd. [plannen]

## Changelog
- Audit BV-01: de planner schrijft id's en zonekleuren geëscaped naar de pagina en schoont ze bij het openen op; de server weigert plannen en ingediende tekeningen met id's of kleuren buiten `[A-Za-z0-9_-]` / `#rrggbb`.
