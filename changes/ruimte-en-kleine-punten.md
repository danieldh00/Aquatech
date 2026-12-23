---
titel: Meer ruimte op de schermen en kleine verbeteringen
---

## Nieuws
- Velden, meldingen, kaarten en knoppen staan nergens meer tegen elkaar aan, ook niet in vensters zoals "Definitief verwijderen" en op Mijn profiel.
- Het takenblok en de bel tonen alleen taken die je zelf kunt doen.
- [magazijn.inzien] Orderpick: bij "Ontvangen zonder inkooporder" is de naam van het artikel goed leesbaar, en een telling zonder verbinding wordt meteen verstuurd zodra er weer verbinding is, ook als je in een locatie bezig bent.
- [offertes.inzien] De online offerte heeft de kleuren van de soort (Handel of Installatie) en zegt bij de knop "Akkoord geven" wat er nog mist.
- [beheer] Het voorbeeld bij Mailteksten toont het logo weer.
- [werkorders.inzien] Een lange omschrijving in de nacalculatie loopt door op de volgende regel.
- Een concept van een offerte of factuur houdt bij het opnieuw openen de keuze "Btw verlegd", ook als die uit staat.
- Zet je "Btw verlegd" op een conceptfactuur weer uit, dan komt het btw-tarief van de regels terug (niet op een aanbetalingsfactuur). Definitieve facturen veranderen niet.

## Changelog
Spacing solved in the shared styles (dialogs, plain forms, table cells, `--space-*` variables that were used but never
defined) with an automatic check on every screen and dialog at 1440 and 375 px. Used or expired shop reset links say so
when opened, without telling whether an account exists. Open tasks need the right to edit. Orderpick sends its queue from
every screen. Online quote: errors at the button, colours of the kind. Mail text preview embeds the logo.
A reopened draft quote or invoice shows "Btw verlegd" from the customer's approved foreign VAT number, not from the saved choice.
A draft invoice keeps the real VAT rate of its lines with reverse charge; finalising writes 0%. Every answer of the shop
password reset takes equally long.
Melding: TAK-0426, TAK-0429, TAK-0430, TAK-0431, TAK-0434, TAK-0435,
TAK-0436.
