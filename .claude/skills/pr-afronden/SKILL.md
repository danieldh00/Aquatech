---
name: pr-afronden
description: NIEUWE stack (backend/, frontend/, ops/). Rond een branch af tot een mergeklare PR: checks lokaal, changes-fragment, standbestand in docs/stand/, ADR, reviews. Voor een PR die alleen hub/ raakt gebruik je /pr-voorbereiden.
---

# PR afronden (nieuwe stack)

Voor PR's van de omzetting (`backend/`, `frontend/`, `ops/`). Raakt de PR alleen `hub/`, gebruik dan
`/pr-voorbereiden`. Raakt hij beide, dan gelden beide lijsten.

1. Lokaal groen, alleen wat geraakt is:
   - backend: `cd backend && php artisan test --filter=<domein>`, `vendor/bin/phpstan analyse`, `vendor/bin/pint --test`
   - frontend: `cd frontend && npm test`, `npm run type-check`, `npm run lint`
   - vangrails (als `.claude/hooks/` of `.githooks/` wijzigt): `node --test ".claude/hooks/*.test.mjs" ".claude/hooks/__tests__/*.test.mjs"`
   Lokaal draait mogelijk een oudere PHP dan het project vraagt; CI is leidend.
2. Fragment: `changes/<korte-naam>.md` volgens `changes/README.md`. Nooit zelf een versie, tag, release,
   `CHANGELOG.md` of `releases.js` aanraken (vangrails blokkeren dat).
3. Stand: **per PR één eigen standbestand** in `docs/stand/` (`docs/stand/<datum>-<korte-naam>.md`: wat is
   gedaan, wat is bevroren of omgezet, wat volgt). Geen gedeeld standbestand bewerken: dat geeft conflicten
   tussen parallelle PR's.
4. Docs: een nieuw besluit krijgt een ADR in `docs/adr/`. Is een domein vanaf deze PR in omzetting, dan komt het
   in `docs/omzetting/bevroren.json` (de vangrail `frozen-domain` blokkeert daarna wijzigingen in `hub/`).
5. Omvang: PR's van de omzetting **mogen groot zijn** (een heel domein met backend, frontend en tests in één
   PR); splits alleen waar dat de review echt helpt. Eén domein per PR.
6. PR-tekst in het Nederlands: wat en waarom, hoe aan de checklist is voldaan (queries, tenant, rechten,
   snelheid), nieuwe dependencies onderbouwd. Bij een scherm de meettabel (oud / nieuw vóór / nieuw na, desktop
   en mobiel, eerste lading, F5 en menuklik) als de PR het laden raakt.
   **Openbare repo: in PR's, commits en code geen namen van personen of klanten, geen klantgegevens, geen
   schermafbeeldingen met gegevens, geen hostnamen of geheimen, geen modelnamen.**
7. Reviews: de **Claude code review en de Claude security review zijn verplicht** op elke PR; nooit mergen
   zonder oordeel. Werk in een draft-PR tot het werk klaar is. Los blokkerende bevindingen op, beantwoord de
   rest kort met reden. Zet reviewlabels nooit zelf; geen admin-merge.
8. Workflow-bestanden (`.github/workflows/`): een PR die ze wijzigt **merget de eigenaar zelf**. Zet zo'n
   wijziging bij voorkeur in een aparte PR en meld het, zodat de rest niet hoeft te wachten.
9. Na de merge: branch weg, stoppen. Een volgende taak begint vers vanaf `origin/master`.
