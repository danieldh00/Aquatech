---
titel: Rooktests voor de nieuwe app
---

## Changelog
Rooktests (`tests/smoke/rooktests.spec.js`) gebruiken de selectors van de Vue-inlogpagina (`#email`, `#password`, knop *Inloggen*) en het dashboard (`.dash h1`) in plaats van die van de oude app. `SMOKE_ORG` vervalt (de nieuwe login heeft geen organisatiecode).
