# frontend/CLAUDE.md

Frontend van AquaTech Hub in de nieuwe stack (ADR 0010): Vue 3 + TypeScript strict + Vite als SPA.
De app draait onder `/app/` (build met base `/app/`, ADR 0012) en staat alleen achter de login; openbare
pagina's en de webshop blijven server-gerenderd (ADR 0014, ADR 0015).
Praat met de API via dezelfde origin (`/api`, `/sanctum`). In development proxyt Vite die paden naar
`php artisan serve` op poort 8000. De oude frontend staat in `hub/frontend/`; daarvoor geldt de `CLAUDE.md` in de root.

## Structuur

- `src/api/<onderwerp>.ts`: API-client per domein. Elk antwoord heeft een Zod-schema; types komen uit
  `z.infer`, nooit los ernaast getypt. Voorbeeld: `src/api/status.ts`.
- `src/api/http.ts`: gedeelde client (`api.request(pad, { method, body, schema })`). Regelt Sanctum-CSRF
  (`XSRF-TOKEN` → `X-XSRF-TOKEN`, één retry bij 419) en same-origin cookies. Nooit zelf `fetch` aanroepen.
  Een 401 (zie hieronder) of een 403 `two_factor_required` meldt de client aan de handler uit
  `src/router/index.ts` (sessie wissen en naar `/inloggen`, of naar `/beveiliging`); de fout gaat daarna gewoon door.
  Een 401 is verwacht (geen sessieverloop) bij `/api/me`, inloggen, de 2FA-uitdaging en uitloggen.
- `src/api/errors.ts`: `ApiError` (met Nederlandse `userMessage`), `ApiValidationError` (422, `fieldErrors`)
  en `ApiContractError` (antwoord wijkt af van het schema).
- `src/session.ts`: ingelogde gebruiker (`session.user`), `refreshSession()`, `signOut()`, `safeRedirect()`.
- `src/router/guard.ts`: routes zijn standaard privé; publiek met `meta: { public: true }`. Zonder 2FA
  kan een gebruiker alleen naar `/beveiliging` (ADR 0013).
- `src/composables/useSubmit.ts`: formulierverzending met `busy`, `error` en `fieldError(veld)` uit 422.
- `public/huisstijl.css`: kleuren, lettertype en maten als CSS-variabelen, op een vast adres zodat ook de webshop
  het kan laden (ADR 0015). `public/app-shell.css`: opmaak van de schil in `index.html`.
- `src/views/`: schermen (één per route). `src/components/`: herbruikbare onderdelen.
- Tests naast de code in `__tests__/`. `src/__tests__/fake-api.ts`: `fakeApi(routes)` voor een eigen
  client, `stubFetch(routes)` voor componenten die de gedeelde `api` gebruiken.

## Regels

- Geen `any`; ESLint `strictTypeChecked` en `vue-tsc` moeten schoon zijn.
- Visueel werk: eerst een mockup met 3 opties, dan pas bouwen (ADR 0018).
- Teksten in het Nederlands. Tijden tonen in Europe/Amsterdam.
- Kleuren en maten komen uit `public/huisstijl.css`. Een component gebruikt alleen de variabelen, nooit een
  letterlijke kleur (geen `#172f5e`, `rgb(...)` of kleurnaam in een component of in `src/assets/`).
- Geen geldberekening in de frontend: bedragen en totalen komen uit de API (ADR 0016). De plannerkern staat wel hier.
- `src/main.ts`, `src/router/index.ts` en `vite.config.ts` wijzigt alleen de kernthread (ADR 0018).

## Snelheid

Vaste bouwregels vanaf de eerste PR (ADR 0014):

1. **Parallel laden.** `modulepreload` voor de hoofdbundel en de route-chunk, lettertypes vooraf laden, en de
   sessie (`/api/me`) en de schermdata tegelijk ophalen met de schermcode. Hoogstens 3 opeenvolgende netwerkrondes.
2. **Kleine hoofdbundel**, richtwaarde 50 KB gzip. Geen barrel-imports (`components/index.ts`), geen globale
   registratie van componenten, elke route lazy (`() => import()`). Zware onderdelen (editor, grafieken,
   datumkiezer) via `defineAsyncComponent`, alleen op het scherm dat ze gebruikt.
   Kop en zijbalk (`AppHeader.vue` + `navigation.ts`) zijn een eigen chunk (`LazyAppHeader.ts`): een menuregel kost
   niets in de hoofdbundel. Zod hoort niet in de hoofdbundel: `/api/me` valideert met een `LazySchema` (`api/me.ts`,
   schema in `api/me-schema.ts`, laadt tegelijk met het verzoek), `errors.ts` controleert de 422-body met de hand.
3. **Cachen.** Bundel en assets met een hash in de naam en immutable koppen, veilig bij een nieuwe versie.
4. **Schil.** Kopbalk en lege zijbalk (breed scherm) staan direct in `index.html` (`public/app-shell.css`), zodat
   ze in beeld zijn bij de eerste tekening; tot de kop-chunk binnen is, tekent `LazyAppHeader.ts` dezelfde klassen.
5. **Alleen achter de login.** Openbare pagina's blijven server-gerenderd.

Meten oud tegen nieuw (Playwright, 5 runs, mediaan, desktop en mobiel 4G met 150 ms RTT en CPU 4x; doel: eerste
lading hoogstens 1,2 keer oud) alleen op een mijlpaal of bij een scherm met nieuwe zware onderdelen. Geen meting per PR.

## Tests

| Soort | Waar | Commando |
|---|---|---|
| Unit (Vitest) | `src/**/__tests__/` | `npm test` |
| E2e, layout, axe (Playwright) | `e2e/` | `npm run test:e2e` |

- Playwright draait tegen de productiebuild (`vite preview`) op 1440 en 375 px. De API wordt per test
  gemockt (`e2e/support/api-mock.ts`, bezoeker `owner`, `guest` of `owner-without-2fa`); er is geen
  backend nodig.
- Nieuwe route? Voeg het scherm toe aan `e2e/support/screens.ts` (met `visitor` als het niet de
  ingelogde gebruiker is). Dan krijgt het automatisch een
  layouttest (overflow, overlap, afgekapte tekst, klikdoelen ≥ 24 px; DOM/CSS, geen screenshots) en een
  axe-controle (WCAG 2.2 AA).
- De workflow voor deze tests volgt in de workflow-PR (`docs/stand/2026-12-12-fundament.md`).
- Bewust overlappende elementen (overlays) krijgen `data-layout-ignore`.
- Een bewust zijwaarts scrollende container krijgt `data-layout-scroll-x`; zonder dat attribuut
  meldt de controle horizontaal scrollen, ook in een verticale scrollzone.
- Lokaal met een voorgeïnstalleerde Chromium: `PW_CHROMIUM_PATH=/pad/naar/chrome npm run test:e2e`.

## Basiscomponenten en schil
- Schermen bouw je met de onderdelen in `src/components/ui/` (`UiButton`, `UiField`, `UiInput`, `UiSelect`, `UiFormGrid`, `UiCard`, `UiPageHeader`, `UiAlert`, `UiPill`, `UiTable`, `UiPager`, `UiDialog`, `UiEmpty`). Stijl wijzig je daar of in `public/huisstijl.css`, nooit per scherm.
- Importeer elk onderdeel rechtstreeks uit zijn bestand: geen verzamelbestand en geen globale registratie (ADR 0014).
- Geen `style`-attribuut of `:style`: de CSP staat alleen stijlbestanden toe. Gebruik een klasse of een vaste keuze als prop.
- De schil (`AppHeader.vue`): navy kopbalk en zijbalk; onder 900 px is de zijbalk een lade achter de knop *Menu*. Een nieuw scherm krijgt een regel in `src/navigation.ts`: met `right` (recht), `module` (Beheer > Modules), `section` (inklapbaar subkopje binnen de groep, regels met hetzelfde subkopje na elkaar) en `count` (badge uit `/api/me`).
- E2E op 375 px: open de lade eerst met `openMenu(page)` uit `e2e/support/menu.ts`.
