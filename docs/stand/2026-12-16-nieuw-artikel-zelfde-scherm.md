# New article = the article screen (TAK-0138)

Melding: TAK-0138. `ArtikelNieuwView.vue` is gone: `/artikelen/artikel/nieuw` renders `ArtikelView.vue` with an empty article (`isNew`, `blankArticle`), so a new and an existing article always show the same cards and fields (Basis, Prijzen en prijsbepaling, Afbeelding en PDF's, Webshoptekst, Verpakkingen, Verzending, Leveranciers, Oude nummers, Gerelateerd, Etiketten, Vracht, Subartikelen). Only the cards that make no sense yet are left out: Mutatie boeken and Code wijzigen. In new mode Basis starts with Artikelgroep, Soort, diameter, draadmaat or a free code.
Blocks that need an id appear as soon as a name is typed: the screen makes the archived draft in the background (800 ms after the name stops changing, same create + archive call as before). Opslaan updates and restores the draft (or creates the article when no draft exists yet) and then replaces the route by `/artikelen/artikel/<id>`. Annuleren deletes the draft. Code, kind and group are fixed once the draft exists. An abandoned tab leaves an archived draft.

## Stale files after a release
`utils/stale-chunk.ts`: on `vite:preloadError` or a router chunk error ("Failed to fetch dynamically imported module") the page reloads once (sessionStorage guard, 1 minute), so an open tab never stays blank until Ctrl+F5. `index.html` was already served no-cache and hashed assets immutable (nginx.conf).
Tests: `ArtikelView.spec.ts` (new article), `ArtikelRouteView.spec.ts`, `stale-chunk.spec.ts`.
