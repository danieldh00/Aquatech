# GitHub-instellingen voor de nieuwe stack (handwerk voor de eigenaar)

Repo-instellingen kan een bouwer niet wijzigen. Deze afvinklijst gaat alleen over wat erbij komt voor `backend/` en `frontend/` (ADR 0010); de bestaande instellingen voor `hub/` blijven zoals ze zijn.

## Volgorde

- [ ] 1. De fundament-PR mergen. Daarmee komen de workflows van de nieuwe stack op `master`.
- [ ] 2. Controleren dat elke nieuwe workflow minstens één keer op `master` of een PR heeft gedraaid en groen is.
- [ ] 3. Pas daarna de nieuwe controles verplicht maken in de ruleset (hieronder).

Niet eerder: een verplichte controle die nog nooit heeft gedraaid blokkeert elke PR.

## Ruleset op `master`: verplichte controles toevoegen

Settings → Rules → Rulesets → de ruleset van `master` → *Require status checks to pass*.

Vijf controles, elk de samenvattende job van een workflow. De naam is exact de naam hieronder.

| Controle | Waarvoor | Toegevoegd |
|---|---|---|
| `nieuw-ci` | Backend: Pint, PHPStan level max, tests op PostgreSQL, dekking minstens 80%. Frontend: ESLint, `vue-tsc`, unit-tests met dekking minstens 80%, build en bundelgrens | [ ] |
| `nieuw-e2e` | Playwright op 1440 en 375 px met layoutcontrole en axe | [ ] |
| `nieuw-guards` | Tests van de vangrails en van de servertaken | [ ] |
| `nieuw-semgrep` | Statische beveiligingsscan | [ ] |
| `nieuw-images` | De images bouwen en de rooktest van de stack | [ ] |

Kies bij het toevoegen als bron *GitHub Actions*.

De workflows hebben geen padfilter: ze starten altijd en slaan zelf over als de PR de nieuwe stack niet raakt. De samenvattende job is dan groen. Controleer dat één keer met een PR die alleen `hub/` raakt.

## Blijft zoals het is

- [ ] *Claude code review* en *Claude security review* blijven verplicht (ADR 0018).
- [ ] De bestaande controles voor `hub/` blijven verplicht.
- [ ] Renovate blijft aan.
