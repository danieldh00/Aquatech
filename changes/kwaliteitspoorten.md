---
titel: Kwaliteitspoorten voor modulegrenzen en toegankelijkheid
---

## Changelog
- Structurele hiaten H-06 en H-18. Nieuwe test `module-boundaries.test.js` (`tools/module-boundaries.js`, baseline `module-boundaries-baseline.json`): een nieuwe verbinding tussen twee mappen onder `src/` laat de test falen; de lijst wordt alleen korter.
- `npm run coverage` draait de testsuite met dekkingsrapport (alleen rapporteren, geen drempel). In CI aanzetten vraagt een wijziging van `ci.yml`, die de eigenaar zelf merget.
- Layoutcheck: de shopschermen van bezoeker en klant gaan op 1440 px ook door axe-core (WCAG 2.0 A en AA, alleen ernstige en kritieke schendingen; `axe-core` als devDependency van `tests/layout`). De bestaande contrastbevindingen staan in `tests/layout/baseline.json`.
- ESLint is bewust niet toegevoegd: de typecontrole en codestijltest dekken ongedefinieerde en ongebruikte namen al grotendeels, en een extra linter met baseline levert te weinig op voor een nieuwe dependency.
