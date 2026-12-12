# ADR 0082: Offline werken bij werkorders

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0017 (offline mee, laat), ADR 0080, ADR 0081

## Besluit
- **Wachtrij voor uren en materiaal in de browser** (`frontend/src/offline/werkorders-offline.ts`): een boeking die geen antwoord krijgt (netwerkfout, `ApiError` status 0) gaat in `localStorage` (`aquatech_wachtrij_werkorders:<gebruiker>`) met haar eigen `client_id`. Versturen gebeurt bij het `online`-event, bij het openen van een werkorder en bij het blok Vandaag. De API kent `client_id` al (ADR 0080): opnieuw versturen boekt nooit dubbel. Geen nieuwe tabel, geen nieuwe route.
- **Weigering blijft zichtbaar**: een boeking die de server weigert (4xx, bijvoorbeeld werkorder afgerond of onbekend artikel) blijft in de lijst *Wacht op verbinding* met de reden en gaat niet vanzelf opnieuw; de gebruiker gooit haar weg. Een serverfout (5xx) of verlopen sessie (401/419) stopt de ronde en probeert het later opnieuw.
- **Offline lezen**: de laatst opgehaalde werkorders (hoogstens 30) en het laatste *Vandaag* staan per gebruiker in `localStorage` (`aquatech_offline_…`). Zonder verbinding toont het scherm die kopie met de tijd ervan; wijzigen van de werkorder zelf kan dan niet, boeken wel.
- **Uitloggen wist de leeskopie** (`signOut` in `session.ts`), zodat de volgende gebruiker van het apparaat geen klantgegevens ziet. De wachtrij blijft, want daar staat werk dat nog niet verstuurd is; alleen dezelfde gebruiker ziet en verstuurt haar.
- **Geen service worker in deze stap.** De app moet één keer met verbinding geopend zijn; slechte of wegvallende verbinding op de klus is het geval dat telt. Een service worker (app-schil offline openen) raakt nginx-koppen en CSP (`worker-src`) en hoort bij de overstap (ADR 0014 punt 4).

## Niet in deze stap
Offline wijzigen van de werkorder zelf (stappen afvinken, opleverrapport), foto's offline uploaden, service worker.
