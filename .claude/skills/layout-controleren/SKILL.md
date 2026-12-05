---
name: layout-controleren
description: De uitlijning van een scherm controleren op 1440 en 375 px met de Playwright-layoutcheck, zonder screenshots.
---

# Layout controleren

Regel van Daniël: uitlijning controleren op 1440 en 375 px, **geen screenshots** in PR of projectbestanden; meet met DOM/CSS.

1. Gebruik de gedeelde klassen uit `hub/frontend/shared/layout.css` (`.form-grid` met `.full`/`.span-2`/`.cols-4`, `.card-grid` + `.card`, `.form-actions`, `.row.actions`), geen eigen marges per scherm.
2. Zorg voor PostgreSQL (`pg_ctlcluster 16 main start`, wachtwoord van `postgres` zetten) en zet `TEST_DATABASE_URL=postgres://postgres:<wachtwoord>@localhost:5432/postgres?sslmode=disable`.
3. Eenmalig: `cd hub/backend && npm ci` en `cd tests/layout && npm ci` (Chromium staat klaar in `/opt/pw-browsers`; geen `playwright install`; gebruik `executablePath: '/opt/pw-browsers/chromium'` als de versie niet past).
4. Draai `cd tests/layout && node layout-check.js [--rol=<rol>]`: elke pagina per rol op 1440 en 375 px door de detectoren (horizontale overflow, elementen buiten hun container, overlap, tabelcellen buiten hun rij, afgekapte tekst, kaarten van ongelijke hoogte; shopschermen ook axe). Nieuwe bevindingen geven exitcode 1; details in `layout-rapport.json`.
5. Los bevindingen op in de CSS/HTML. Alleen met een reden mag een bevinding in `tests/layout/baseline.json` (`--update-baseline`); die lijst wordt alleen korter.
6. Een nieuwe pagina of tabblad: voeg hem toe aan `pagesPerRole` in `layout-check.js` (of de lijst `ARTICLE_TABS`/Beheer-secties), anders wordt hij niet gecontroleerd.
7. Klantreizen (gastbestelling, offerte tot factuur): `npm run e2e` in `tests/layout`. CI (`layout.yml`) draait beide automatisch bij wijzigingen in `hub/frontend/`, `hub/backend/src/webshop/` of `tests/layout/`.
