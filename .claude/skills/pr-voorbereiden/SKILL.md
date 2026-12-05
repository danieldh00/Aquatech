---
name: pr-voorbereiden
description: Een codewijziging afronden als PR: tests, changes-fragment, README, push, auto-merge, attributie.
---

# PR voorbereiden

1. Branch vers vanaf `origin/master` (`claude/<naam>`), nooit op `master`.
2. Draai alleen de geraakte tests (`node --test test/<naam>.test.js`), daarna `npm run typecheck` en `npm run codestyle`. Voor een bredere run: PostgreSQL via `TEST_DATABASE_URL`.
3. Wijzigt `hub/`: voeg `changes/<korte-naam>.md` toe (formaat: `changes/README.md`). Nooit `version`, `CHANGELOG.md` of `frontend/nieuws/releases.js`. Alleen docs/CI zonder effect: label `geen-releasenotes`.
4. Features, modules, instellingen of setup: werk `README.md` bij. Verandert de werkwijze: ook `docs/WERKWIJZE.md` en AGENTS.md.
5. UI geraakt: uitlijning op 1440 en 375 px via DOM/CSS, geen screenshots.
6. Push, open de PR met de attributieregels bovenaan de beschrijving, wijs Daniël toe als assignee en reviewer.
7. Zet auto-merge aan (`gh api -X PUT repos/danieldh00/aquatech/pulls/<n>/ccr/auto_merge -f merge_method=squash`). Mergen alleen na echt groene CI plus Claude code review en security review; nooit een bypass. Workflow-bestand gewijzigd: Daniël merget zelf.
8. Na de merge stopt de thread.
