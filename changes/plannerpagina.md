---
titel: Beregeningsplanner in de nieuwe versie
---

## Nieuws
- [plannen] De beregeningsplanner draait in de nieuwe versie op de nieuwe server. Hij werkt en ziet eruit zoals je gewend bent; plannen, je eigen artikelen en prijzen komen uit de nieuwe versie.

## Changelog
Nieuwe stack (ADR 0077): `/app/beregening/` als tweede pagina van de Vite-build. Schermcode van de oude planner ongewijzigd als ES-modules in `frontend/src/planner/ui`, brug `src/planner/page.ts` (helpers van de oude app, `fetch` naar de Laravel-API met CSRF, inloggen/terug). Eigen CSP voor de planner (`planner-headers.conf`: wasm, workers, blob), pdf.js en tesseract als vendorbestanden. `GET /api/catalog` (assortiment, prijzen, btw, voorraad). Uit review PR 695: plan verwijderen alleen eigenaar of beheer, lock en controle bij inlezen sproeierbibliotheek, plannenlijst meldt afkappen op 2000. Geen nieuwe dependencies.
