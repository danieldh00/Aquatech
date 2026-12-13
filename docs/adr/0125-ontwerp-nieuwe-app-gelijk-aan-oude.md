# ADR 0125: Nieuwe app ziet er 1-op-1 uit als de oude

- Status: aangenomen
- Datum: 2026-12-13

## Context

De eigenaar testte de nieuwe stack op de telefoon: dashboard en menu weken duidelijk af van de oude app. Zijn opdracht: geen verschil zien, op alle schermen, met herbruikbare componenten. Het ontwerp van de oude app (`hub/frontend`) is dus het ontwerp. Er komen geen mockup-opties.

## Besluit

- De oude app is de referentie. Per scherm vergelijken we Playwright-schermafbeeldingen van oud en nieuw op 1440 en 375 px; het verschil moet weg, ook ontbrekende knoppen, velden, kolommen en filters. Bewijs staat in de projectbestanden (`design-pariteit/`).
- Kopbalk, zijbalk en dashboard staan nu in de oude stijl. Stijl zit in `public/huisstijl.css` (variabelen) en `public/app-shell.css` (schil), niet per scherm. Alleen variabelen, geen vaste kleuren in componenten.
- Zijbalk: groepen ingeklapt, alleen de groep van de open pagina staat open (accordeon); inklapbaar tot iconen (`aquatech_nav_compact`).
- De demobalk "In ontwikkeling" is weggehaald (noindex blijft).
- Waar een oude kleur de WCAG-AA-controle niet haalt (grijze tekst, groen en oranje, avatar, klikdoelen onder 24 px), is die iets donkerder of groter dan in de oude app. De CI blijft strenger dan de oude app; dit is het enige bewuste verschil.
- Beheer blijft een uitklapbare groep met subkopjes, omdat de Beheer-pagina's hier aparte schermen zijn.

## Gevolgen

Zoeken in de zijbalk, de bel, het blok Openstaande taken en de menuregels Mijn portaal, Klantdossiers en Hoofdbeheer ontbreken nog; ze vragen backend (`/api/search`, taken, meldingen) en volgen in een volgende golf.
