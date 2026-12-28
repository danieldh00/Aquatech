---
titel: Offertes opvolgen en verkooporders aanpassen
bump: minor
---

## Nieuws
- [offertes.inzien] In de lijst Offertes filter je op offertes die binnenkort verlopen, al verlopen zijn, of akkoord zijn zonder dat er iets mee gedaan is. De laatste staan ook als taak op het dashboard.
- [offertes.bewerken] Vink offertes aan en verleng hun geldigheid in één keer.
- [offertes.bewerken] Een concept meldt dat artikelprijzen zijn gewijzigd en werkt ze bij als je dat wilt.
- [offertes.bewerken] Een verwijderde regel zet je terug met "Ongedaan maken".
- [offertes.bewerken] Je ziet wanneer een klant een herinnering krijgt en zet die per offerte uit.
- [offertes.volledig] Een verwijderde offerte haal je terug via het filter "Verwijderd".
- Een klant met een verlopen offerte vraagt met één knop een nieuwe aan.
- [verkooporders.bewerken] Pas het afleveradres, e-mailadres en telefoonnummer van een bestelling aan zolang die niet verzonden is.
- [verkooporders.bewerken] Bij het wijzigen van een bestelling zie je de nieuwe prijzen en het totaal voordat je opslaat.
- [verkooporders.bewerken] Verstuur de bevestiging opnieuw, of maak met "Opnieuw bestellen" een nieuwe bestelling van een oude.
- [verkooporders.volledig] Bij annuleren krijgt de klant een mail met de reden, als je dat wilt.
- [verkooporders.inzien] Filter bestellingen op periode en op "Wacht op betaling". Bestellingen die op betaling wachten staan ook als taak op het dashboard.
- Een klant krijgt een mail als een niet betaalde webshopbestelling vervalt.

## Changelog
- Melding: TAK-0541. Quote states (`QuoteStates`) in the list and on the dashboard, bulk extension, today's prices on a concept, undo of a removed line, reminder per quote, restore of a deleted quote, renewal request by the customer. The margin comes with the preview; `POST /api/quotes/margin` is removed.
- Melding: TAK-0544. Sales orders: details can be corrected (`PUT /orders/{order}/details`), a change shows its prices first (`changes/preview`), mails for a cancelled and a lapsed order, confirmation again, order again, filters on period and payment (also in the Excel export).
