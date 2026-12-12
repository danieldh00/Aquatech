# ADR 0014: Vaste bouwregels voor de snelheid van de SPA

**Status:** geldig · **Besluit van:** Daniël, 2026-12-12

## Besluit
Deze regels gelden vanaf de eerste PR van de SPA:

1. **Parallel laden.** `modulepreload` voor de hoofdbundel en de route-chunk, lettertypes vooraf laden, en de sessie (`/api/me`) en de schermdata tegelijk ophalen met de schermcode. Hoogstens 3 opeenvolgende netwerkrondes.
2. **Kleine hoofdbundel**, richtwaarde 50 KB gzip. Geen barrel-imports, geen globale registratie van componenten, elke route lazy. Zware onderdelen (editor, grafieken, datumkiezer) via `defineAsyncComponent`, alleen op het scherm dat ze gebruikt.
3. **Cachen.** Bundel en assets met een hash in de naam en immutable koppen, veilig bij een nieuwe versie.
4. **Schil.** De kopbalk staat direct in `index.html`, zodat het scherm meteen in beeld is.
5. **Openbare pagina's blijven server-gerenderd.** De SPA staat alleen achter de login.

**Meten** oud tegen nieuw: Playwright, 5 runs, mediaan, desktop en mobiel 4G (150 ms RTT, CPU 4x). Doel: de eerste lading is hoogstens 1,2 keer die van de oude app. Meten gebeurt alleen op mijlpalen, of bij een scherm met nieuwe zware onderdelen. Er is geen verplichte meting per PR en geen stopmoment na een pilot.

## Reden
Les uit een eerdere omzetting: daar was de eerste lading na de omzetting ruim 1,6 tot 2 keer trager dan de oude server-gerenderde app. De eerdere Vue-poging in dit project is om dezelfde reden teruggedraaid (ADR 0001). De oorzaken waren steeds dezelfde: na elkaar laden, een grote hoofdbundel en een leeg scherm tot de code er is.

Een meting op elke PR vertraagt het werk sterk. Het gaat om de regels die worden toegepast, niet om de meting zelf.

## Gevolg
- De regels staan in `frontend/CLAUDE.md` (sectie *Snelheid*) en gelden voor elk nieuw scherm.
- Een review wijst een barrel-import, een niet-lazy route of een globaal geregistreerd component af.
