# Klantdossier per locatie: 1-op-1 met de oude app

- Gedaan: Installatiedossier in de opbouw van de oude app: bannerkop met logo en samenvatting, Locatie-kaart, per installatie kaart met gegevens (adres, oplevering, afgetekend door, uitgevoerd door, offerte, ontwerp), ontwerpregel, opmerkingen, foto's per fase met label "Alleen intern" en vinkje "Ook interne foto's", zone-indeling met l/u, leiding en druk, geplaatste materialen, tabellen Meldingen, Materialen op deze locatie en Offertes. API geeft per installatie nu ook plan, materialen en zonegegevens mee (alleen voor medewerkers).
- Volgt: plannerpagina vergelijken, seizoen-instellingenscherm.

## Plannerpagina
- Gedaan: de plannerpagina zelf (tekencode en opmaak) was al de oude code; het verschil zat in de schil. Nu heeft de pagina de zijbalk van de oude app (iconenrail, uitklapbaar, op een telefoon een lade achter de menuknop) uit dezelfde lijst als de rest van de app (`src/planner/nav.ts`). Beregeningsplanner staat nu zelf in het menu (Planner & werk) via een `href`-item (`NavLink.vue`). Zoekveld in de lade van de planner volgt niet (alleen in de gewone schil).

## Seizoensherinneringen
- Gedaan: scherm in de indeling van het oude Beheer-scherm (een kaart met uitleg, per herinnering een vak met Onderwerp, Dag, Maand en Tekst, knop Opslaan). Aan/uit blijft de module Seizoensherinneringen; het portaaladres komt uit het webadres van de omgeving en heeft geen eigen veld.
