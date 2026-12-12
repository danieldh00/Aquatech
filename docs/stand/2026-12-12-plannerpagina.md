# Stand 2026-12-12: plannerpagina in de nieuwe frontend (golf 4)

## Wat er staat
- `/app/beregening/` is de Beregeningsplanner als eigen pagina van de frontend-build (ADR 0077): oude schermcode als modules in `frontend/src/planner/ui`, rekenkern in `src/planner/kern`, brug in `src/planner/page.ts`.
- Eigen CSP (`planner-headers.conf`) en vendorbestanden (pdf.js, tesseract) onder `/app/beregening/vendor/`; smoketest controleert pagina, CSP, redirect en cache.
- `GET /api/catalog` voor het eigen assortiment in de planner.
- Na inloggen keert de SPA terug naar de planner (`terug=/beregening/...`).
- Reviewpunten uit PR 695: verwijderen alleen door eigenaar of beheer (zoals oud), sproeierbibliotheek inlezen met lock en gecontroleerde tellingen, de plannenlijst meldt als hij is afgekapt op 2000.

## Wat volgt
- Plan herkennen met AI (eigen sleutel `anthropicApiKey`, daglimiet, opslag van uitkomsten, leren) en tekening indienen zonder account (contactgegevens, captcha, melding).
- Link naar de webshop en "Alles in winkelwagen" zodra de shop op de nieuwe API draait.
- `plan_omzetten` en "Offerte maken" naar de nieuwe offertes (thread Offertes).

## Handwerk voor de eigenaar
- Geen.
