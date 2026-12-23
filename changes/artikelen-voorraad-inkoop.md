---
titel: Artikelen, voorraad en inkoop verbeterd
---

## Nieuws
- [voorraad.bewerken] Voorraad boeken heeft bovenaan de knoppen "Excel inlezen" en "Excel downloaden".
- [voorraad.inzien] Artikelen waarvoor je geen voorraad bijhoudt, houden een bestelling niet meer tegen.
- [voorraad.bewerken] Een boeking die door een slechte verbinding opnieuw wordt verstuurd, telt maar één keer.
- [artikelen.inzien] Wat je op de artikelpagina hebt getypt, blijft staan als je een ander blok opslaat of voorraad boekt.
- [inkoop.inzien] Goedkeuren en versturen slaat eerst op wat er op het scherm staat, zodat de leverancier de juiste bestelling krijgt.
- [inkoop.inzien] Komt een inkooporder in meer zendingen binnen, dan telt de vracht van alle zendingen mee in de kostprijs.
- [inkoop.inzien] Bevestigt een nieuwe prijslijst de huidige prijs, dan vervalt een oude prijs die nog klaarstond.
- [inkoop.inzien, artikelen.inzien] Inkooporders, zendingen en meer artikelblokken waarschuwen als je weggaat zonder op te slaan.

## Changelog
- Artikelen (TAK-0391): blokken op de artikelpagina overschrijven elkaars invoer niet, bulk bewerken voert een gelukte stap niet twee keer door, artikel zoeken filtert op de server, knoppen volgen de rechten.
- Voorraad (TAK-0389, TAK-0407): artikelen zonder voorraad bijhouden worden niet gereserveerd of afgeboekt, handmatige boekingen en samenstellen hebben een `client_id`, bulk boeken alleen voor de gecontroleerde invoer, telling bevriest onder een vergrendeling, Excel tot 5000 regels.
- Inkoop (TAK-0388): vracht van gedeelde inkooporders wordt opgeteld (`shipments.freight_applied_at`), bestelhoeveelheid en levertijd wachten mee met een latere prijs, een bij GO! aangemelde opdracht wordt alleen bij GO! geannuleerd, bestelvoorstellen worden vergrendeld bij het bijwerken.
